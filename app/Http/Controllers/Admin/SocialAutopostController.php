<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BlogPost;
use App\Models\Scopes\TenantScope;
use App\Models\SocialAutopostAccount;
use App\Models\SocialAutopostLog;
use App\Models\SocialAutopostSetting;
use App\Services\SocialAutopostDispatcher;
use App\Services\SocialAutopostService;
use App\Support\EditorialBlogMatrix;
use App\Support\SocialPlatformCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class SocialAutopostController extends Controller
{
    public function __construct(
        private readonly SocialAutopostService $service,
        private readonly SocialAutopostDispatcher $dispatcher
    ) {}

    public function index(Request $request): View
    {
        $tid = $this->tenantId();
        $platforms = SocialPlatformCatalog::all();
        $groups = SocialPlatformCatalog::GROUPS;
        $pillars = EditorialBlogMatrix::PILLARS;
        $logStatus = trim((string) $request->query('log_status', ''));
        $logPlatform = trim((string) $request->query('log_platform', ''));

        $rssUrl = function_exists('tenant_url') ? tenant_url('/blog/feed.xml') : url('/blog/feed.xml');
        $jsonFeedUrl = function_exists('tenant_url') ? tenant_url('/blog/feed.json') : url('/blog/feed.json');

        $callbackUrls = [];
        foreach ($platforms as $slug => $meta) {
            if (! empty($meta['supports_oauth'])) {
                $path = route('admin.blog.social-autopost.oauth.callback', ['platform' => $slug], false);
                $callbackUrls[$slug] = function_exists('tenant_url') ? tenant_url($path) : url($path);
            }
        }

        // Self-heal missing social_autopost_* tables on upgraded Hostinger installs (never crash with HTTP 500)
        $boot = SocialAutopostSetting::ensureTablesExist();
        $tablesReady = $boot['ready'];
        $setupError = $boot['error'];
        $tablesAutoCreated = $boot['created'];

        $settings = SocialAutopostSetting::makeDefault($tid);
        $accounts = collect();
        $accountsByPlatform = collect();
        $logs = new LengthAwarePaginator([], 0, 20, 1, ['path' => $request->url(), 'query' => $request->query()]);
        $summary = [
            'connected' => 0,
            'active' => 0,
            'queued' => 0,
            'sent_today' => 0,
            'total_sent' => 0,
            'failed' => 0,
            'daily_limit' => 30,
            'master_enabled' => false,
        ];
        $accountPayloadJson = (object) [];

        if ($tablesReady) {
            try {
                $settings = SocialAutopostSetting::forTenant($tid);

                $accounts = SocialAutopostAccount::query()
                    ->withoutGlobalScope(TenantScope::class)
                    ->where('tenant_id', $tid)
                    ->orderByDesc('is_enabled')
                    ->orderBy('platform')
                    ->orderBy('id')
                    ->get();

                $accountsByPlatform = $accounts->groupBy('platform');

                $logsQuery = SocialAutopostLog::query()
                    ->withoutGlobalScope(TenantScope::class)
                    ->with([
                        'account' => static fn ($q) => $q->withoutGlobalScope(TenantScope::class),
                        'blogPost' => static fn ($q) => $q->withoutGlobalScope(TenantScope::class),
                    ])
                    ->where('tenant_id', $tid)
                    ->latest('id');

                if (in_array($logStatus, ['queued', 'sent', 'failed', 'skipped'], true)) {
                    $logsQuery->where('status', $logStatus);
                }
                if ($logPlatform !== '' && SocialPlatformCatalog::exists($logPlatform)) {
                    $logsQuery->where('platform', $logPlatform);
                }

                $logs = $logsQuery->paginate(20)->withQueryString();
                $summary = $this->service->summary($tid);

                $mapped = [];
                foreach ($accounts as $a) {
                    $mapped[$a->id] = [
                        'id' => $a->id,
                        'platform' => (string) $a->platform,
                        'label' => (string) $a->label,
                        'connection_mode' => (string) $a->connection_mode,
                        'is_enabled' => (bool) $a->is_enabled,
                        'auto_post_new_blogs' => (bool) $a->auto_post_new_blogs,
                        'max_posts_per_day' => (int) $a->max_posts_per_day,
                        'max_posts_per_run' => (int) $a->max_posts_per_run,
                        'min_interval_minutes' => (int) $a->min_interval_minutes,
                        'include_image' => (bool) $a->include_image,
                        'caption_template' => (string) ($a->caption_template ?? ''),
                        'extra_hashtags' => (string) ($a->extra_hashtags ?? ''),
                        'categories_filter' => is_array($a->categories_filter) ? $a->categories_filter : [],
                        'public_config' => is_array($a->public_config) ? $a->public_config : [],
                        'masked_secrets' => $a->maskedCredentials(),
                        'oauth_ready' => $a->publicValue('client_id') !== '' && $a->credential('client_secret') !== '',
                        'oauth_redirect_url' => route('admin.blog.social-autopost.oauth.redirect', $a->id),
                    ];
                }
                $accountPayloadJson = $mapped === [] ? (object) [] : $mapped;
            } catch (Throwable $e) {
                Log::error('SocialAutopostController::index error: '.$e->getMessage(), ['tenant_id' => $tid]);
                $tablesReady = false;
                $setupError = $e->getMessage();
            }
        }

        return view('admin.blog.social-autopost', compact(
            'settings',
            'platforms',
            'groups',
            'pillars',
            'accounts',
            'accountsByPlatform',
            'logs',
            'summary',
            'rssUrl',
            'jsonFeedUrl',
            'callbackUrls',
            'accountPayloadJson',
            'logStatus',
            'logPlatform',
            'tablesReady',
            'setupError',
            'tablesAutoCreated'
        ));
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        if ($guard = $this->ensureTablesOrRedirect()) {
            return $guard;
        }

        $data = $request->validate([
            'bulk_queue_limit' => 'required|integer|min:0|max:500',
            'posts_per_run' => 'required|integer|min:1|max:200',
            'daily_global_limit' => 'required|integer|min:1|max:2000',
            'min_interval_minutes' => 'required|integer|min:0|max:1440',
            'rss_feed_limit' => 'nullable|integer|min:5|max:100',
            'default_caption_template' => 'nullable|string|max:2000',
            'default_hashtags' => 'nullable|string|max:400',
            'include_categories' => 'nullable|array',
            'include_categories.*' => 'string|max:80',
        ]);

        $categories = array_values(array_filter(array_map('trim', (array) ($data['include_categories'] ?? []))));

        try {
            $settings = SocialAutopostSetting::forTenant($this->tenantId());
            $settings->fill([
                'is_enabled' => $request->boolean('is_enabled'),
                'auto_queue_on_publish' => $request->boolean('auto_queue_on_publish'),
                'dispatch_immediately_on_single_publish' => $request->boolean('dispatch_immediately_on_single_publish'),
                'auto_queue_on_bulk_generate' => $request->boolean('auto_queue_on_bulk_generate'),
                'bulk_queue_limit' => (int) $data['bulk_queue_limit'],
                'posts_per_run' => (int) $data['posts_per_run'],
                'daily_global_limit' => (int) $data['daily_global_limit'],
                'min_interval_minutes' => (int) $data['min_interval_minutes'],
                'rss_feed_limit' => (int) ($data['rss_feed_limit'] ?? 30),
                'default_caption_template' => trim((string) ($data['default_caption_template'] ?? '')) ?: SocialPlatformCatalog::DEFAULT_CAPTION_TEMPLATE,
                'default_hashtags' => trim((string) ($data['default_hashtags'] ?? '')),
                'include_categories' => $categories !== [] ? $categories : null,
                'utm_enabled' => $request->boolean('utm_enabled'),
                'never_repost_duplicates' => $request->boolean('never_repost_duplicates'),
            ])->save();

            AuditLog::record('social_autopost.settings_saved', "Updated blog social autopost settings (enabled={$settings->is_enabled}, daily_limit={$settings->daily_global_limit}, bulk_cap={$settings->bulk_queue_limit})");

            return redirect()->route('admin.blog.social-autopost.index')->with('success', 'Global Blog Social Autopost limits & caption settings saved!');
        } catch (Throwable $e) {
            Log::error('SocialAutopostController::saveSettings error: '.$e->getMessage());

            return redirect()->route('admin.blog.social-autopost.index')->with('error', 'Could not save autopost settings: '.Str::limit($e->getMessage(), 180));
        }
    }

    public function storeAccount(Request $request): RedirectResponse
    {
        if ($guard = $this->ensureTablesOrRedirect()) {
            return $guard;
        }

        $slugs = implode(',', SocialPlatformCatalog::slugs());
        $data = $request->validate([
            'account_id' => 'nullable|integer',
            'platform' => "required|string|in:{$slugs}",
            'label' => 'nullable|string|max:120',
            'connection_mode' => 'required|string|in:native_api,webhook_bridge,rss_only',
            'max_posts_per_day' => 'required|integer|min:1|max:500',
            'max_posts_per_run' => 'required|integer|min:1|max:100',
            'min_interval_minutes' => 'required|integer|min:0|max:1440',
            'caption_template' => 'nullable|string|max:2000',
            'extra_hashtags' => 'nullable|string|max:300',
            'categories_filter' => 'nullable|array',
            'categories_filter.*' => 'string|max:80',
            'public' => 'nullable|array',
            'public.*' => 'nullable|string|max:500',
            'secrets' => 'nullable|array',
            'secrets.*' => 'nullable|string|max:2000',
            'clear_secrets' => 'nullable|array',
            'clear_secrets.*' => 'string|max:80',
        ]);

        $tid = $this->tenantId();
        $meta = SocialPlatformCatalog::get($data['platform']);
        if (! $meta) {
            return back()->with('error', 'Unsupported social platform.');
        }

        $mode = (string) $data['connection_mode'];
        if ($mode === 'native_api' && empty($meta['supports_native_api'])) {
            $mode = 'webhook_bridge';
        }

        // Strict HTTPS / SSRF validation on any user-supplied URL field before saving
        $urlInputs = [
            'Bridge Webhook URL' => trim((string) data_get($data, 'secrets.bridge_webhook_url', '')),
            'Webhook URL' => trim((string) data_get($data, 'secrets.webhook_url', '')),
            'Site URL' => trim((string) data_get($data, 'public.site_url', '')),
            'Instance URL' => trim((string) data_get($data, 'public.instance_url', '')),
            'PDS Server URL' => trim((string) data_get($data, 'public.pds_url', '')),
        ];
        foreach ($urlInputs as $fieldLabel => $val) {
            if ($val !== '') {
                $check = SocialAutopostDispatcher::validateOutboundUrl($val);
                if (! $check['ok']) {
                    return back()->withInput($request->except('secrets'))->with('error', "{$fieldLabel}: {$check['error']}");
                }
            }
        }

        try {
            $accountId = ! empty($data['account_id']) ? (int) $data['account_id'] : null;
            if ($accountId !== null) {
                $account = SocialAutopostAccount::query()
                    ->withoutGlobalScope(TenantScope::class)
                    ->where('tenant_id', $tid)
                    ->find($accountId);
                if (! $account) {
                    return redirect()->route('admin.blog.social-autopost.index')->with('error', 'Social account not found.');
                }
            } else {
                $account = new SocialAutopostAccount(['tenant_id' => $tid, 'platform' => $data['platform']]);
            }

            $allowedPublicKeys = array_column((array) ($meta['public_fields'] ?? []), 'key');
            $cleanPublic = [];
            foreach ($allowedPublicKeys as $pk) {
                $v = trim((string) data_get($data, "public.{$pk}", ''));
                if ($v !== '') {
                    $cleanPublic[$pk] = $v;
                }
            }

            $allowedSecretKeys = array_merge(
                array_column((array) ($meta['secret_fields'] ?? []), 'key'),
                ['bridge_webhook_url', 'bridge_bearer_token', 'bridge_signing_secret']
            );
            $incomingSecrets = [];
            foreach ($allowedSecretKeys as $sk) {
                $v = trim((string) data_get($data, "secrets.{$sk}", ''));
                if ($v !== '') {
                    $incomingSecrets[$sk] = $v;
                }
            }
            $clearSecrets = array_values(array_intersect(
                $allowedSecretKeys,
                array_map('strval', (array) ($data['clear_secrets'] ?? []))
            ));

            $cats = array_values(array_filter(array_map('trim', (array) ($data['categories_filter'] ?? []))));

            $account->fill([
                'tenant_id' => $tid,
                'platform' => $data['platform'],
                'label' => trim((string) ($data['label'] ?? '')) ?: (string) $meta['name'],
                'connection_mode' => $mode,
                'is_enabled' => $request->boolean('is_enabled', true),
                'auto_post_new_blogs' => $request->boolean('auto_post_new_blogs', true),
                'max_posts_per_day' => (int) $data['max_posts_per_day'],
                'max_posts_per_run' => (int) $data['max_posts_per_run'],
                'min_interval_minutes' => (int) $data['min_interval_minutes'],
                'include_image' => $request->boolean('include_image', true),
                'caption_template' => trim((string) ($data['caption_template'] ?? '')) ?: null,
                'extra_hashtags' => trim((string) ($data['extra_hashtags'] ?? '')) ?: null,
                'categories_filter' => $cats !== [] ? $cats : null,
                'public_config' => $cleanPublic !== [] ? $cleanPublic : null,
            ]);
            $account->mergeCredentials($incomingSecrets, $clearSecrets);
            $account->save();

            AuditLog::record(
                $accountId ? 'social_autopost.account_updated' : 'social_autopost.account_connected',
                "Saved social autopost account '{$account->label}' ({$account->platform} / {$account->connection_mode}, {$account->max_posts_per_day}/day)",
                $account
            );

            $readyNote = ($mode === 'rss_only' || $account->isReadyToDispatch())
                ? 'Ready to autopost!'
                : 'Saved — finish adding the required API key / OAuth authorization or switch to Easy Webhook Bridge to start sending.';

            return redirect()->route('admin.blog.social-autopost.index')->with('success', "Saved {$account->label} ({$account->max_posts_per_day} posts/day limit). {$readyNote}");
        } catch (Throwable $e) {
            Log::error('SocialAutopostController::storeAccount error: '.$e->getMessage());

            return redirect()->route('admin.blog.social-autopost.index')->with('error', 'Could not save social connection: '.Str::limit($e->getMessage(), 180));
        }
    }

    public function toggleAccount(int $account): RedirectResponse
    {
        if ($guard = $this->ensureTablesOrRedirect()) {
            return $guard;
        }

        $model = $this->findTenantAccount($account);
        if (! $model) {
            return redirect()->route('admin.blog.social-autopost.index')->with('error', 'Social account not found.');
        }

        $model->forceFill(['is_enabled' => ! $model->is_enabled])->save();

        $state = $model->is_enabled ? 'ENABLED' : 'PAUSED';
        AuditLog::record('social_autopost.account_toggled', "{$state} social account '{$model->label}' ({$model->platform})", $model);

        return back()->with('success', "{$model->label} is now {$state}.");
    }

    public function testAccount(int $account): RedirectResponse
    {
        if ($guard = $this->ensureTablesOrRedirect()) {
            return $guard;
        }

        $model = $this->findTenantAccount($account);
        if (! $model) {
            return redirect()->route('admin.blog.social-autopost.index')->with('error', 'Social account not found.');
        }

        try {
            $result = $this->dispatcher->testConnection($model);
        } catch (Throwable $e) {
            Log::warning('SocialAutopostController::testAccount error: '.$e->getMessage());
            $result = ['ok' => false, 'http_status' => null, 'message' => 'Connection error: '.$e->getMessage()];
        }

        $model->forceFill([
            'last_tested_at' => now(),
            'last_test_status' => $result['ok'] ? 'ok' : 'error',
            'last_test_message' => Str::limit((string) $result['message'], 490),
            'last_error' => $result['ok'] ? null : Str::limit((string) $result['message'], 900),
        ])->save();

        AuditLog::record('social_autopost.account_tested', "Tested '{$model->label}' ({$model->platform}): ".($result['ok'] ? 'OK' : 'FAIL'), $model);

        return back()->with(
            $result['ok'] ? 'success' : 'error',
            ($result['ok'] ? '✅ ' : '❌ ')."{$model->label}: {$result['message']}"
        );
    }

    public function destroyAccount(int $account): RedirectResponse
    {
        if ($guard = $this->ensureTablesOrRedirect()) {
            return $guard;
        }

        $model = $this->findTenantAccount($account);
        if (! $model) {
            return redirect()->route('admin.blog.social-autopost.index')->with('error', 'Social account not found.');
        }

        $label = $model->label;
        $platform = $model->platform;
        $model->delete();

        AuditLog::record('social_autopost.account_deleted', "Removed social autopost account '{$label}' ({$platform})");

        return back()->with('success', "Disconnected '{$label}'.");
    }

    public function queueLatest(Request $request): RedirectResponse
    {
        if ($guard = $this->ensureTablesOrRedirect()) {
            return $guard;
        }

        $data = $request->validate([
            'count' => 'required|integer|min:1|max:500',
            'category' => 'nullable|string|max:80',
            'account_ids' => 'nullable|array',
            'account_ids.*' => 'integer',
        ]);

        try {
            $ids = ! empty($data['account_ids']) ? array_map('intval', $data['account_ids']) : null;
            $res = $this->service->queueLatestUnposted(
                count: (int) $data['count'],
                accountIds: $ids,
                category: $data['category'] ?? null,
                tenantId: $this->tenantId()
            );

            if ($res['queued'] === 0) {
                return back()->with('warning', 'No new social posts queued — check that at least one account is enabled with valid credentials and has unposted published blogs.');
            }

            if ($request->boolean('run_immediately')) {
                $run = $this->service->runQueue(
                    limitOverride: null,
                    platformFilter: null,
                    tenantId: $this->tenantId(),
                    ignoreCooldown: $request->boolean('ignore_cooldown')
                );

                return back()->with('success', "Queued {$res['queued']} social job(s) across {$res['blogs_picked']} blog(s) → Dispatched {$run['sent']} immediately (failed: {$run['failed']}, remaining deferred by quota/cooldown: ".($run['deferred_quota'] + $run['deferred_cooldown']).').');
            }

            return back()->with('success', "Queued {$res['queued']} social autopost job(s) from {$res['blogs_picked']} latest unposted blog(s)! Click \"Run Queue Now\" or let cron drip them out.");
        } catch (Throwable $e) {
            Log::error('SocialAutopostController::queueLatest error: '.$e->getMessage());

            return back()->with('error', 'Failed to queue blogs: '.Str::limit($e->getMessage(), 180));
        }
    }

    public function queueSinglePost(Request $request, int $post): RedirectResponse
    {
        if ($guard = $this->ensureTablesOrRedirect()) {
            return $guard;
        }

        $blogPost = BlogPost::query()->withoutGlobalScope(TenantScope::class)->find($post);
        if (! $blogPost) {
            return back()->with('error', 'Blog article not found.');
        }

        if (! $this->service->isPostEligible($blogPost)) {
            return back()->with('warning', "Cannot autopost '{$blogPost->title}' because it is a draft or blocked duplicate.");
        }

        try {
            $force = $request->boolean('force');
            $res = $this->service->queuePost($blogPost, accountIds: null, force: $force, respectAutoFlag: false);

            if ($res['queued'] === 0) {
                return back()->with('warning', "No accounts queued for '{$blogPost->title}' (either no active connected platforms yet, category filtered out, or already posted).");
            }

            if ($request->boolean('send_now')) {
                $run = $this->service->runQueue(
                    limitOverride: $res['queued'],
                    platformFilter: null,
                    tenantId: $this->tenantId(),
                    ignoreCooldown: true
                );

                return back()->with('success', "'{$blogPost->title}': queued {$res['queued']} → sent {$run['sent']} (failed: {$run['failed']}).");
            }

            return back()->with('success', "Queued '{$blogPost->title}' for {$res['queued']} active social platform(s)!");
        } catch (Throwable $e) {
            Log::error('SocialAutopostController::queueSinglePost error: '.$e->getMessage());

            return back()->with('error', 'Failed to queue article: '.Str::limit($e->getMessage(), 180));
        }
    }

    public function runNow(Request $request): RedirectResponse
    {
        if ($guard = $this->ensureTablesOrRedirect()) {
            return $guard;
        }

        $data = $request->validate([
            'limit' => 'nullable|integer|min:1|max:500',
            'platform' => 'nullable|string|max:40',
        ]);

        try {
            $limit = ! empty($data['limit']) ? (int) $data['limit'] : null;
            $platform = trim((string) ($data['platform'] ?? '')) ?: null;

            $stats = $this->service->runQueue(
                limitOverride: $limit,
                platformFilter: $platform,
                tenantId: $this->tenantId(),
                dryRun: false,
                ignoreCooldown: $request->boolean('ignore_cooldown')
            );

            AuditLog::record('social_autopost.manual_run', "Dispatched {$stats['sent']} social posts (failed={$stats['failed']}, quota_deferred={$stats['deferred_quota']}, cooldown_deferred={$stats['deferred_cooldown']})");

            $msg = "Autopost run complete — Sent: {$stats['sent']} | Failed: {$stats['failed']} | Skipped: {$stats['skipped']} | Deferred by daily/run quota: {$stats['deferred_quota']} | Deferred by cooldown: {$stats['deferred_cooldown']}.";

            return back()->with($stats['failed'] > 0 && $stats['sent'] === 0 ? 'warning' : 'success', $msg);
        } catch (Throwable $e) {
            Log::error('SocialAutopostController::runNow error: '.$e->getMessage());

            return back()->with('error', 'Autopost run failed: '.Str::limit($e->getMessage(), 180));
        }
    }

    public function retryFailed(): RedirectResponse
    {
        if ($guard = $this->ensureTablesOrRedirect()) {
            return $guard;
        }

        $count = SocialAutopostLog::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $this->tenantId())
            ->where('status', 'failed')
            ->update([
                'status' => 'queued',
                'error_message' => null,
                'scheduled_at' => now(),
                'updated_at' => now(),
            ]);

        return back()->with('success', "Re-queued {$count} failed social post(s) for retry.");
    }

    public function clearQueued(): RedirectResponse
    {
        if ($guard = $this->ensureTablesOrRedirect()) {
            return $guard;
        }

        $count = SocialAutopostLog::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $this->tenantId())
            ->where('status', 'queued')
            ->delete();

        return back()->with('success', "Cleared {$count} pending queued social post(s).");
    }

    public function destroyLog(int $log): RedirectResponse
    {
        if ($guard = $this->ensureTablesOrRedirect()) {
            return $guard;
        }

        $entry = SocialAutopostLog::query()
            ->withoutGlobalScope(TenantScope::class)
            ->find($log);

        if (! $entry) {
            return back()->with('warning', 'Log entry already removed.');
        }
        if ((int) $entry->tenant_id !== $this->tenantId()) {
            abort(403);
        }
        $entry->delete();

        return back()->with('success', 'Removed log entry.');
    }

    // =========================================================================
    // 1-CLICK OAUTH 2.0 CONNECT (Facebook, Tumblr, LinkedIn, X, Pinterest, Reddit, Blogger)
    // =========================================================================

    public function oauthRedirect(Request $request, int $account): RedirectResponse
    {
        if ($guard = $this->ensureTablesOrRedirect()) {
            return $guard;
        }

        $model = $this->findTenantAccount($account);
        if (! $model) {
            return redirect()->route('admin.blog.social-autopost.index')->with('error', 'Social account not found.');
        }

        $meta = $model->platformMeta();
        if (empty($meta['supports_oauth']) || empty($meta['oauth_meta']['authorize_url'])) {
            return redirect()->route('admin.blog.social-autopost.index')->with('error', "{$model->label} uses direct API key/webhook instead of OAuth redirect.");
        }

        $clientId = $model->publicValue('client_id');
        $clientSecret = $model->credential('client_secret');
        if ($clientId === '' || $clientSecret === '') {
            return redirect()->route('admin.blog.social-autopost.index')->with('error', "First save both the Client ID / App ID and Client Secret inside {$model->label}, then click 1-Click OAuth Connect.");
        }

        $state = Str::random(40);
        $callbackPath = route('admin.blog.social-autopost.oauth.callback', ['platform' => $model->platform], false);
        $callbackUrl = function_exists('tenant_url') ? tenant_url($callbackPath) : url($callbackPath);

        $oauthMeta = (array) $meta['oauth_meta'];
        $params = array_merge([
            'client_id' => $clientId,
            'redirect_uri' => $callbackUrl,
            'response_type' => 'code',
            'scope' => (string) ($oauthMeta['scopes'] ?? ''),
            'state' => $state,
        ], (array) ($oauthMeta['extra_params'] ?? []));

        $sessionPayload = [
            'state' => $state,
            'account_id' => $model->id,
            'platform' => (string) $model->platform,
            'tenant_id' => $this->tenantId(),
            'callback_url' => $callbackUrl,
            'expires_at' => now()->addMinutes(15)->timestamp,
        ];

        if (! empty($oauthMeta['pkce'])) {
            $verifier = SocialAutopostDispatcher::base64UrlEncode(random_bytes(48));
            $challenge = SocialAutopostDispatcher::base64UrlEncode(hash('sha256', $verifier, true));
            $params['code_challenge'] = $challenge;
            $params['code_challenge_method'] = 'S256';
            $sessionPayload['code_verifier'] = $verifier;
        }

        $request->session()->put('social_autopost_oauth', $sessionPayload);

        return redirect()->away($oauthMeta['authorize_url'].'?'.http_build_query($params));
    }

    public function oauthCallback(Request $request, string $platform): RedirectResponse
    {
        if ($guard = $this->ensureTablesOrRedirect()) {
            return $guard;
        }

        $sessionData = $request->session()->pull('social_autopost_oauth');
        if (! is_array($sessionData)
            || ($sessionData['platform'] ?? '') !== $platform
            || (int) ($sessionData['tenant_id'] ?? 0) !== $this->tenantId()
            || (int) ($sessionData['expires_at'] ?? 0) < now()->timestamp) {
            return redirect()->route('admin.blog.social-autopost.index')->with('error', 'OAuth session expired or invalid. Please click 1-Click OAuth Connect again.');
        }

        $incomingState = (string) $request->query('state', '');
        if ($incomingState === '' || ! hash_equals((string) ($sessionData['state'] ?? ''), $incomingState)) {
            return redirect()->route('admin.blog.social-autopost.index')->with('error', 'OAuth state mismatch (CSRF check failed).');
        }

        if ($request->filled('error')) {
            return redirect()->route('admin.blog.social-autopost.index')->with('error', 'OAuth authorization denied: '.Str::limit((string) $request->query('error_description', $request->query('error')), 180));
        }

        $code = trim((string) $request->query('code', ''));
        if ($code === '') {
            return redirect()->route('admin.blog.social-autopost.index')->with('error', 'OAuth callback missing authorization code.');
        }

        $account = $this->findTenantAccount((int) ($sessionData['account_id'] ?? 0));
        if (! $account) {
            return redirect()->route('admin.blog.social-autopost.index')->with('error', 'OAuth target social account no longer exists.');
        }

        $meta = $account->platformMeta();
        $tokenUrl = (string) data_get($meta, 'oauth_meta.token_url', '');
        $clientId = $account->publicValue('client_id');
        $clientSecret = $account->credential('client_secret');
        $callbackUrl = (string) ($sessionData['callback_url'] ?? '');

        try {
            $req = Http::timeout(20)->asForm()->acceptJson();
            $form = [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $callbackUrl,
            ];

            if (! empty($sessionData['code_verifier'])) {
                $form['code_verifier'] = (string) $sessionData['code_verifier'];
            }

            if (in_array($platform, ['reddit', 'twitter', 'pinterest'], true)) {
                $req = $req->withBasicAuth($clientId, $clientSecret);
                if ($platform === 'reddit') {
                    $req = $req->withHeaders(['User-Agent' => 'RemitovaBlogAutopost/1.0']);
                }
            } else {
                $form['client_id'] = $clientId;
                $form['client_secret'] = $clientSecret;
            }

            $tokenRes = $req->post($tokenUrl, $form);
            if (! $tokenRes->successful() || ! $tokenRes->json('access_token')) {
                return redirect()->route('admin.blog.social-autopost.index')->with('error', "OAuth token exchange failed for {$account->label} (HTTP {$tokenRes->status()}): ".Str::limit($tokenRes->body(), 180));
            }

            $accessToken = (string) $tokenRes->json('access_token');
            $refreshToken = (string) ($tokenRes->json('refresh_token') ?? '');
            $expiresIn = (int) ($tokenRes->json('expires_in') ?? 0);
            $publicCfg = is_array($account->public_config) ? $account->public_config : [];
            $note = '';

            // Auto-discover Facebook managed Page token & Page ID so user doesn't have to copy manually
            if ($platform === 'facebook') {
                try {
                    $pagesRes = Http::timeout(15)->get('https://graph.facebook.com/v21.0/me/accounts', ['access_token' => $accessToken]);
                    $pages = $pagesRes->successful() ? (array) $pagesRes->json('data', []) : [];
                    if ($pages !== []) {
                        $desiredId = $account->publicValue('page_id');
                        $chosen = collect($pages)->first(static fn ($p) => $desiredId !== '' && (string) ($p['id'] ?? '') === $desiredId) ?? $pages[0];
                        if (! empty($chosen['access_token']) && ! empty($chosen['id'])) {
                            $accessToken = (string) $chosen['access_token'];
                            $publicCfg['page_id'] = (string) $chosen['id'];
                            $note = ' Auto-linked Facebook Page: '.($chosen['name'] ?? $chosen['id']).'.';
                        }
                    }
                } catch (Throwable) {
                    // Keep user access token if page lookup timed out
                }
            }

            // Auto-discover LinkedIn person URN if empty
            if ($platform === 'linkedin' && empty($publicCfg['author_urn'])) {
                try {
                    $me = Http::timeout(15)->withToken($accessToken)->get('https://api.linkedin.com/v2/userinfo');
                    if ($me->successful() && $me->json('sub')) {
                        $publicCfg['author_urn'] = 'urn:li:person:'.$me->json('sub');
                        $note = ' Auto-detected LinkedIn URN.';
                    }
                } catch (Throwable) {
                    // Best-effort auto-discovery
                }
            }

            $creds = ['access_token' => $accessToken];
            if ($refreshToken !== '') {
                $creds['refresh_token'] = $refreshToken;
            }
            $account->mergeCredentials($creds);
            $account->forceFill([
                'connection_mode' => 'native_api',
                'is_enabled' => true,
                'public_config' => $publicCfg,
                'oauth_expires_at' => $expiresIn > 0 ? now()->addSeconds($expiresIn) : null,
                'last_tested_at' => now(),
                'last_test_status' => 'ok',
                'last_test_message' => 'OAuth 2.0 authorization completed successfully.',
                'last_error' => null,
            ])->save();

            AuditLog::record('social_autopost.oauth_connected', "Connected {$account->label} ({$platform}) via OAuth 2.0", $account);

            return redirect()->route('admin.blog.social-autopost.index')->with('success', "✅ Connected {$account->label} via OAuth 2.0 (tokens encrypted).{$note}");
        } catch (Throwable $e) {
            Log::error("SocialAutopostController::oauthCallback ({$platform}) error: ".$e->getMessage());

            return redirect()->route('admin.blog.social-autopost.index')->with('error', "OAuth connection error for {$account->label}: ".Str::limit($e->getMessage(), 180));
        }
    }

    private function tenantId(): int
    {
        return function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1;
    }

    private function ensureTablesOrRedirect(): ?RedirectResponse
    {
        $boot = SocialAutopostSetting::ensureTablesExist();
        if ($boot['ready']) {
            return null;
        }

        return redirect()
            ->route('admin.blog.social-autopost.index')
            ->with('error', 'Social Autopost database tables are not migrated yet. Please run `php artisan migrate --force` on your server. Details: '.Str::limit((string) ($boot['error'] ?? 'missing tables'), 180));
    }

    private function findTenantAccount(int $accountId): ?SocialAutopostAccount
    {
        if ($accountId <= 0) {
            return null;
        }

        $account = SocialAutopostAccount::query()
            ->withoutGlobalScope(TenantScope::class)
            ->find($accountId);

        if (! $account) {
            return null;
        }

        if ((int) $account->tenant_id !== $this->tenantId()) {
            abort(403);
        }

        return $account;
    }
}
