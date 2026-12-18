<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */

namespace App\Services;

use App\Models\BlogPost;
use App\Models\Scopes\TenantScope;
use App\Models\SocialAutopostAccount;
use App\Models\SocialAutopostLog;
use App\Models\SocialAutopostSetting;
use App\Support\BlogDuplicateDetector;
use App\Support\BrandingConfig;
use App\Support\SocialPlatformCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Orchestrates blog social autoposting:
 *  - Respects master switch, per-platform daily caps, per-run caps, global daily cap & cooldown windows
 *  - Caps bulk-generated blog queueing via `bulk_queue_limit` so bulk 2,000-post runs never spam accounts
 *  - Strictly skips draft or duplicate-blocked (`duplicate_of_id !== null`) articles
 *  - Generates platform-fitted captions preserving URLs + optional UTM parameters + unique branded OG card URLs
 */
class SocialAutopostService
{
    public function __construct(
        private readonly SocialAutopostDispatcher $dispatcher
    ) {}

    public function buildCanonicalUrl(BlogPost $post): string
    {
        $path = '/blog/'.rawurlencode((string) $post->slug);
        if (function_exists('tenant_url')) {
            return tenant_url($path);
        }

        return url($path);
    }

    public function buildTargetUrl(BlogPost $post, SocialAutopostAccount $account, SocialAutopostSetting $settings): string
    {
        $base = $this->buildCanonicalUrl($post);
        if (! $settings->utm_enabled) {
            return $base;
        }

        $sep = str_contains($base, '?') ? '&' : '?';

        return $base.$sep.http_build_query([
            'utm_source' => (string) $account->platform,
            'utm_medium' => 'social',
            'utm_campaign' => 'blog_autopost',
        ]);
    }

    public function buildAbsoluteImageUrl(string $path): string
    {
        $clean = trim($path);
        if ($clean === '') {
            return '';
        }
        if (str_starts_with($clean, 'http://') || str_starts_with($clean, 'https://')) {
            return $clean;
        }

        return function_exists('tenant_url') ? tenant_url($clean) : url($clean);
    }

    public function buildHashtags(BlogPost $post, SocialAutopostAccount $account, SocialAutopostSetting $settings): string
    {
        $parts = [];
        $category = (string) ($post->category ?: '');
        $catTag = $this->containsLegacyMarketingCopy($category) ? '' : preg_replace('/[^A-Za-z0-9]/', '', ucwords($category));
        if (is_string($catTag) && $catTag !== '') {
            $parts[] = '#'.$catTag;
        }

        $tags = is_array($post->tags) ? $post->tags : [];
        foreach (array_slice($tags, 0, 3) as $tag) {
            if ($this->containsLegacyMarketingCopy((string) $tag)) continue;
            $clean = preg_replace('/[^A-Za-z0-9]/', '', ucwords((string) $tag));
            if (is_string($clean) && $clean !== '') {
                $parts[] = '#'.$clean;
            }
        }

        $extraRaw = trim((string) ($account->extra_hashtags ?: $settings->default_hashtags ?: ''));
        if ($this->containsLegacyMarketingCopy($extraRaw)) {
            $extraRaw = '#ITServices #Software #Cloud #Cybersecurity #Remitova';
        }
        if ($extraRaw !== '') {
            foreach (preg_split('/[\s,]+/', $extraRaw) ?: [] as $tok) {
                $t = trim($tok);
                if ($t !== '') {
                    $parts[] = str_starts_with($t, '#') ? $t : '#'.preg_replace('/[^A-Za-z0-9_]/', '', $t);
                }
            }
        }

        $unique = [];
        $seen = [];
        foreach ($parts as $h) {
            $k = strtolower($h);
            if ($h !== '#' && ! isset($seen[$k])) {
                $seen[$k] = true;
                $unique[] = $h;
            }
        }

        return implode(' ', array_slice($unique, 0, 7));
    }

    public function formatCaption(
        BlogPost $post,
        SocialAutopostAccount $account,
        SocialAutopostSetting $settings,
        ?string $targetUrl = null
    ): string {
        $url = $targetUrl ?: $this->buildTargetUrl($post, $account, $settings);
        $meta = $account->platformMeta();
        $maxChars = max(120, (int) ($meta['max_chars'] ?? 2000));
        $brand = (string) (BrandingConfig::site()['trade_name'] ?? 'Remitova');
        $hashtags = $this->buildHashtags($post, $account, $settings);
        $excerpt = trim((string) ($post->excerpt ?: Str::limit(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $post->content))), 190)));

        $tpl = trim((string) ($account->caption_template ?: $settings->default_caption_template ?: SocialPlatformCatalog::DEFAULT_CAPTION_TEMPLATE));
        if ($this->containsLegacyMarketingCopy($tpl)) {
            $tpl = SocialPlatformCatalog::DEFAULT_CAPTION_TEMPLATE;
        }
        $rendered = strtr($tpl, [
            '{title}' => trim((string) $post->title),
            '{excerpt}' => $excerpt,
            '{url}' => $url,
            '{category}' => trim((string) ($post->category ?: 'Editorial')),
            '{hashtags}' => $hashtags,
            '{brand}' => $brand,
            '{reading_time}' => (string) $post->reading_time,
        ]);
        $rendered = trim((string) preg_replace("/\n{3,}/", "\n\n", $rendered));

        if (mb_strlen($rendered) <= $maxChars) {
            return $rendered;
        }

        // Compact fit while ALWAYS keeping the link intact (essential for 280-char X & 300-char Bluesky)
        $linkTail = "\n\n{$url}";
        $shortTags = $hashtags !== '' ? ' '.implode(' ', array_slice(explode(' ', $hashtags), 0, 2)) : '';
        $budget = $maxChars - mb_strlen($linkTail) - mb_strlen($shortTags);

        if ($budget < 40) {
            $shortTags = '';
            $budget = max(20, $maxChars - mb_strlen($linkTail));
        }

        $title = Str::limit(trim((string) $post->title), $budget, '…');

        return trim($title.$shortTags.$linkTail);
    }

    /**
     * Eligible strictly when published and NOT flagged by BlogDuplicateDetector.
     */
    public function isPostEligible(BlogPost $post): bool
    {
        if (! $post->is_published) {
            return false;
        }
        if (! empty($post->duplicate_of_id)) {
            return false;
        }
        if ($post->published_at !== null && $post->published_at->isFuture()) {
            return false;
        }

        // Keep archived marketplace editorial out of scheduled and manual social publishing,
        // even if an administrator or legacy import marks an old article as published again.
        return BlogPost::query()->whereKey($post->getKey())->remitovaVisible()->exists();
    }

    /**
     * Queue a single blog post for enabled (or explicitly chosen) accounts.
     *
     * @param  array<int, int>|null  $accountIds
     * @return array{queued: int, skipped: int}
     */
    public function queuePost(
        BlogPost $post,
        ?array $accountIds = null,
        bool $force = false,
        bool $respectAutoFlag = true,
        ?Carbon $scheduledAt = null
    ): array {
        if (! SocialAutopostSetting::tableReady() || ! $this->isPostEligible($post)) {
            return ['queued' => 0, 'skipped' => 1];
        }

        $tid = (int) ($post->tenant_id ?: (function_exists('current_tenant_id') ? (current_tenant_id() ?: 1) : 1));
        $settings = SocialAutopostSetting::forTenant($tid);

        if (! $force && is_array($settings->include_categories) && $settings->include_categories !== []) {
            $allowed = array_map(static fn ($c) => strtolower(trim((string) $c)), array_filter($settings->include_categories));
            if ($allowed !== [] && ! in_array(strtolower(trim((string) $post->category)), $allowed, true)) {
                return ['queued' => 0, 'skipped' => 1];
            }
        }

        $q = SocialAutopostAccount::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tid)
            ->where('connection_mode', '!=', 'rss_only');

        if ($accountIds !== null && $accountIds !== []) {
            $q->whereIn('id', array_map('intval', $accountIds));
        } else {
            $q->where('is_enabled', true);
            if ($respectAutoFlag) {
                $q->where('auto_post_new_blogs', true);
            }
        }

        $accounts = $q->orderBy('id')->get();
        $queued = 0;
        $skipped = 0;

        foreach ($accounts as $account) {
            if (! $account->isReadyToDispatch()) {
                $skipped++;
                continue;
            }
            if (! $force && ! $account->acceptsCategory($post->category)) {
                $skipped++;
                continue;
            }

            if (! $force && $settings->never_repost_duplicates) {
                $already = SocialAutopostLog::query()
                    ->withoutGlobalScope(TenantScope::class)
                    ->where('account_id', $account->id)
                    ->where('blog_post_id', $post->id)
                    ->whereIn('status', ['queued', 'sent'])
                    ->exists();
                if ($already) {
                    $skipped++;
                    continue;
                }
            }

            $targetUrl = $this->buildTargetUrl($post, $account, $settings);
            $caption = $this->formatCaption($post, $account, $settings, $targetUrl);
            $ogUrl = $this->buildAbsoluteImageUrl($post->resolvedOgImagePath());

            SocialAutopostLog::query()->withoutGlobalScope(TenantScope::class)->create([
                'tenant_id' => $tid,
                'account_id' => $account->id,
                'blog_post_id' => $post->id,
                'platform' => (string) $account->platform,
                'connection_mode' => (string) $account->connection_mode,
                'status' => 'queued',
                'caption_preview' => $caption,
                'target_url' => $targetUrl,
                'image_url' => $ogUrl,
                'attempts' => 0,
                'scheduled_at' => $scheduledAt ?? now(),
            ]);
            $queued++;
        }

        return ['queued' => $queued, 'skipped' => $skipped];
    }

    /**
     * Hook invoked when an admin publishes a single blog article from CMS.
     *
     * @return array{queued: int, sent: int, failed: int}
     */
    public function handleSingleBlogPublished(BlogPost $post, bool $allowAutopost = true): array
    {
        if (! $allowAutopost || ! SocialAutopostSetting::tableReady() || ! $this->isPostEligible($post)) {
            return ['queued' => 0, 'sent' => 0, 'failed' => 0];
        }

        $tid = (int) ($post->tenant_id ?: (function_exists('current_tenant_id') ? (current_tenant_id() ?: 1) : 1));
        $settings = SocialAutopostSetting::forTenant($tid);

        if (! $settings->is_enabled || ! $settings->auto_queue_on_publish) {
            return ['queued' => 0, 'sent' => 0, 'failed' => 0];
        }

        $res = $this->queuePost($post, accountIds: null, force: false, respectAutoFlag: true);
        $sent = 0;
        $failed = 0;

        if ($res['queued'] > 0 && $settings->dispatch_immediately_on_single_publish) {
            $run = $this->runQueue(limitOverride: null, platformFilter: null, tenantId: $tid);
            $sent = $run['sent'];
            $failed = $run['failed'];
        }

        return ['queued' => $res['queued'], 'sent' => $sent, 'failed' => $failed];
    }

    /**
     * Hook invoked after Bulk Blog Generator inserts rows — strictly capped at `bulk_queue_limit`!
     *
     * @param  array<int, string>  $insertedSlugs
     * @return array{blogs_picked: int, queued: int}
     */
    public function handleBulkBlogsGenerated(array $insertedSlugs, ?int $tenantId = null): array
    {
        if ($insertedSlugs === [] || ! SocialAutopostSetting::tableReady()) {
            return ['blogs_picked' => 0, 'queued' => 0];
        }

        $tid = $tenantId ?? (function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1);
        $settings = SocialAutopostSetting::forTenant($tid);

        if (! $settings->is_enabled || ! $settings->auto_queue_on_bulk_generate || (int) $settings->bulk_queue_limit <= 0) {
            return ['blogs_picked' => 0, 'queued' => 0];
        }

        $cap = min(500, max(1, (int) $settings->bulk_queue_limit));
        $slice = array_slice(array_values(array_unique($insertedSlugs)), 0, $cap);

        $postsQuery = BlogPost::query()
            ->withoutGlobalScope(TenantScope::class)
            ->remitovaVisible()
            ->whereIn('slug', $slice)
            ->where('is_published', true);

        if (Schema::hasColumn('blog_posts', 'tenant_id')) {
            $postsQuery->where('tenant_id', $tid);
        }
        if (BlogDuplicateDetector::hasColumn('duplicate_of_id')) {
            $postsQuery->whereNull('duplicate_of_id');
        }

        $posts = $postsQuery
            ->orderByDesc('id')
            ->limit($cap)
            ->get();

        $totalQueued = 0;
        $picked = 0;
        foreach ($posts as $idx => $post) {
            $r = $this->queuePost(
                $post,
                accountIds: null,
                force: false,
                respectAutoFlag: true,
                scheduledAt: now()->addSeconds($idx * 5)
            );
            if ($r['queued'] > 0) {
                $picked++;
                $totalQueued += $r['queued'];
            }
        }

        return ['blogs_picked' => $picked, 'queued' => $totalQueued];
    }

    /**
     * Queue the exact number `$count` of latest published unposted blog articles.
     *
     * @param  array<int, int>|null  $accountIds
     * @return array{blogs_picked: int, queued: int, skipped: int}
     */
    public function queueLatestUnposted(
        int $count,
        ?array $accountIds = null,
        ?string $category = null,
        ?int $tenantId = null
    ): array {
        if (! SocialAutopostSetting::tableReady()) {
            return ['blogs_picked' => 0, 'queued' => 0, 'skipped' => 0];
        }

        $tid = $tenantId ?? (function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1);
        $limit = min(500, max(1, $count));

        $accQuery = SocialAutopostAccount::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tid)
            ->where('connection_mode', '!=', 'rss_only');

        if ($accountIds !== null && $accountIds !== []) {
            $accQuery->whereIn('id', array_map('intval', $accountIds));
        } else {
            $accQuery->where('is_enabled', true);
        }

        $targetAccounts = $accQuery->get()->filter(static fn (SocialAutopostAccount $a) => $a->isReadyToDispatch())->values();
        if ($targetAccounts->isEmpty()) {
            return ['blogs_picked' => 0, 'queued' => 0, 'skipped' => 0];
        }
        $ids = $targetAccounts->pluck('id')->all();

        $postsQuery = BlogPost::query()
            ->withoutGlobalScope(TenantScope::class)
            ->remitovaVisible()
            ->where('is_published', true)
            ->where(static function ($q): void {
                $q->whereNull('published_at')->orWhere('published_at', '<=', now());
            });

        if (Schema::hasColumn('blog_posts', 'tenant_id')) {
            $postsQuery->where('tenant_id', $tid);
        }
        if (BlogDuplicateDetector::hasColumn('duplicate_of_id')) {
            $postsQuery->whereNull('duplicate_of_id');
        }

        if ($category !== null && trim($category) !== '') {
            $postsQuery->where('category', trim($category));
        }

        // Fetch enough recent candidates to find `$limit` distinct unposted posts cleanly
        $candidates = $postsQuery->orderByDesc('published_at')->orderByDesc('id')->limit(min(2000, $limit * 4))->get();

        $picked = 0;
        $queued = 0;
        $skipped = 0;

        foreach ($candidates as $post) {
            if ($picked >= $limit) {
                break;
            }
            $r = $this->queuePost($post, accountIds: $ids, force: false, respectAutoFlag: false);
            if ($r['queued'] > 0) {
                $picked++;
                $queued += $r['queued'];
            } else {
                $skipped += $r['skipped'];
            }
        }

        return ['blogs_picked' => $picked, 'queued' => $queued, 'skipped' => $skipped];
    }

    /**
     * Dispatch pending queued social posts while strictly enforcing:
     *  - global daily_global_limit
     *  - global posts_per_run (or explicit $limitOverride)
     *  - per-account max_posts_per_day
     *  - per-account max_posts_per_run
     *  - per-account min_interval_minutes cooldown (unless $ignoreCooldown = true)
     *
     * @return array{processed: int, sent: int, failed: int, skipped: int, deferred_quota: int, deferred_cooldown: int}
     */
    public function runQueue(
        ?int $limitOverride = null,
        ?string $platformFilter = null,
        ?int $tenantId = null,
        bool $dryRun = false,
        bool $ignoreCooldown = false,
        ?Carbon $now = null
    ): array {
        $stats = [
            'processed' => 0,
            'sent' => 0,
            'failed' => 0,
            'skipped' => 0,
            'deferred_quota' => 0,
            'deferred_cooldown' => 0,
        ];

        if (! SocialAutopostSetting::tableReady()) {
            return $stats;
        }

        $ts = $now ?? now();
        $tenantIds = $tenantId !== null
            ? [$tenantId]
            : SocialAutopostLog::query()
                ->withoutGlobalScope(TenantScope::class)
                ->where('status', 'queued')
                ->distinct()
                ->pluck('tenant_id')
                ->map(static fn ($v) => (int) $v)
                ->all();

        foreach ($tenantIds as $tid) {
            $settings = SocialAutopostSetting::forTenant($tid);
            $sentTodayGlobal = SocialAutopostLog::query()
                ->withoutGlobalScope(TenantScope::class)
                ->where('tenant_id', $tid)
                ->where('status', 'sent')
                ->whereDate('sent_at', $ts->toDateString())
                ->count();

            $globalDailyRemaining = max(0, (int) $settings->daily_global_limit - $sentTodayGlobal);
            $runCap = $limitOverride !== null ? max(1, min(500, $limitOverride)) : max(1, (int) $settings->posts_per_run);

            $logsQuery = SocialAutopostLog::query()
                ->withoutGlobalScope(TenantScope::class)
                ->with(['account' => static fn ($q) => $q->withoutGlobalScope(TenantScope::class), 'blogPost' => static fn ($q) => $q->withoutGlobalScope(TenantScope::class)])
                ->where('tenant_id', $tid)
                ->where('status', 'queued')
                ->where(static function ($q) use ($ts): void {
                    $q->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', $ts);
                })
                ->orderBy('scheduled_at')
                ->orderBy('id')
                ->limit(500);

            if ($platformFilter !== null && trim($platformFilter) !== '') {
                $logsQuery->where('platform', trim($platformFilter));
            }

            $logs = $logsQuery->get();
            $sentThisRunGlobal = 0;
            $sentThisRunPerAccount = [];
            $accountCache = [];
            $initialCoolingDown = [];

            foreach ($logs as $log) {
                if ($sentThisRunGlobal >= $runCap || $globalDailyRemaining <= 0) {
                    $stats['deferred_quota']++;
                    continue;
                }

                $accId = (int) $log->account_id;
                $account = $accountCache[$accId] ?? $log->account;
                $post = $log->blogPost;

                if (! $account || ! $account->is_enabled || ! $account->isReadyToDispatch()) {
                    $stats['skipped']++;
                    if (! $dryRun && ! $account) {
                        $log->update(['status' => 'skipped', 'error_message' => 'Account removed.']);
                    }
                    continue;
                }
                if (! isset($accountCache[$accId])) {
                    $accountCache[$accId] = $account;
                    $initialCoolingDown[$accId] = $account->isCoolingDown($ts);
                }

                if (! $post || ! $this->isPostEligible($post)) {
                    $stats['skipped']++;
                    if (! $dryRun) {
                        $log->update([
                            'status' => 'skipped',
                            'error_message' => 'Skipped: blog article is draft, deleted, or blocked by duplicate-content guard.',
                        ]);
                    }
                    continue;
                }

                // Per-account daily limit
                if ($account->remainingDailyQuota($ts) <= 0) {
                    $stats['deferred_quota']++;
                    continue;
                }

                // Per-account per-run limit
                $accRunSent = $sentThisRunPerAccount[$accId] ?? 0;
                $accRunMax = max(1, (int) $account->max_posts_per_run);
                if ($accRunSent >= $accRunMax) {
                    $stats['deferred_quota']++;
                    continue;
                }

                // Cooldown evaluated against pre-run last_posted_at so max_posts_per_run sends cleanly inside an eligible run window
                if (! $ignoreCooldown && ! empty($initialCoolingDown[$accId])) {
                    $stats['deferred_cooldown']++;
                    continue;
                }

                $stats['processed']++;
                if ($dryRun) {
                    $stats['sent']++;
                    $sentThisRunGlobal++;
                    $globalDailyRemaining--;
                    $sentThisRunPerAccount[$accId] = $accRunSent + 1;
                    continue;
                }

                $canonicalUrl = $this->buildCanonicalUrl($post);
                $targetUrl = $log->target_url ?: $this->buildTargetUrl($post, $account, $settings);
                $caption = $log->caption_preview ?: $this->formatCaption($post, $account, $settings, $targetUrl);
                $ogUrl = $log->image_url ?: $this->buildAbsoluteImageUrl($post->resolvedOgImagePath());
                $featuredUrl = $this->buildAbsoluteImageUrl($post->resolvedFeaturedImage());
                $hashtags = $this->buildHashtags($post, $account, $settings);

                $result = $this->dispatcher->dispatch($account, $post, [
                    'caption' => $caption,
                    'url' => $targetUrl,
                    'canonical_url' => $canonicalUrl,
                    'image_url' => $ogUrl,
                    'featured_image_url' => $featuredUrl,
                    'hashtags' => $hashtags,
                    'tags' => is_array($post->tags) ? $post->tags : [],
                ]);

                if ($result['ok']) {
                    $log->forceFill([
                        'status' => 'sent',
                        'attempts' => (int) $log->attempts + 1,
                        'http_status' => $result['http_status'],
                        'external_post_id' => $result['external_id'],
                        'external_post_url' => $result['external_url'],
                        'response_excerpt' => $result['response'],
                        'error_message' => null,
                        'sent_at' => $ts,
                    ])->save();

                    $account->recordSuccessfulSend($ts);
                    $stats['sent']++;
                    $sentThisRunGlobal++;
                    $globalDailyRemaining--;
                    $sentThisRunPerAccount[$accId] = $accRunSent + 1;
                } else {
                    $log->forceFill([
                        'status' => 'failed',
                        'attempts' => (int) $log->attempts + 1,
                        'http_status' => $result['http_status'],
                        'response_excerpt' => $result['response'],
                        'error_message' => $result['error'] ?: 'Unknown dispatch error.',
                    ])->save();

                    $account->recordFailedSend((string) ($result['error'] ?: 'Unknown dispatch error.'));
                    $stats['failed']++;
                }
            }
        }

        return $stats;
    }

    /** Prevent stale automotive campaigns from being emitted if an old custom value survives migration. */
    private function containsLegacyMarketingCopy(string $text): bool
    {
        return preg_match('/\\b(?:automotive|vehicles?|cars?|dealers?|dealerships?|showrooms?|auctions?|mechanics?|garages?|spare parts|vehicle imports?|test drives?|NTSA|KRA import|voitures|votara|kenya auto deals|kenyaautodeals|KenyaCars|CarReviews|AutoImport|BuyCarsKenya|UsedCars|CarsForSale|VehicleMarket|KRAImport)\\b|\\b\\d+%\\s*off\\b|discount|save money/i', $text) === 1;
    }

    /**
     * Quick summary stats for Admin Blog CMS & Social Autopost header badges.
     *
     * @return array{connected: int, active: int, queued: int, sent_today: int, total_sent: int, failed: int, daily_limit: int, master_enabled: bool}
     */
    public function summary(?int $tenantId = null): array
    {
        $empty = [
            'connected' => 0,
            'active' => 0,
            'queued' => 0,
            'sent_today' => 0,
            'total_sent' => 0,
            'failed' => 0,
            'daily_limit' => 30,
            'master_enabled' => false,
        ];

        if (! SocialAutopostSetting::tableReady()) {
            return $empty;
        }

        try {
            $tid = $tenantId ?? (function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1);
            $settings = SocialAutopostSetting::forTenant($tid);

            $accounts = SocialAutopostAccount::query()
                ->withoutGlobalScope(TenantScope::class)
                ->where('tenant_id', $tid)
                ->get();

            $active = $accounts->filter(static fn (SocialAutopostAccount $a) => $a->is_enabled && ($a->connection_mode === 'rss_only' || $a->isReadyToDispatch()))->count();

            return [
                'connected' => $accounts->count(),
                'active' => $active,
                'queued' => SocialAutopostLog::query()->withoutGlobalScope(TenantScope::class)->where('tenant_id', $tid)->where('status', 'queued')->count(),
                'sent_today' => SocialAutopostLog::query()->withoutGlobalScope(TenantScope::class)->where('tenant_id', $tid)->where('status', 'sent')->whereDate('sent_at', now()->toDateString())->count(),
                'total_sent' => SocialAutopostLog::query()->withoutGlobalScope(TenantScope::class)->where('tenant_id', $tid)->where('status', 'sent')->count(),
                'failed' => SocialAutopostLog::query()->withoutGlobalScope(TenantScope::class)->where('tenant_id', $tid)->where('status', 'failed')->count(),
                'daily_limit' => (int) $settings->daily_global_limit,
                'master_enabled' => (bool) $settings->is_enabled,
            ];
        } catch (Throwable $e) {
            Log::warning('SocialAutopostService::summary fallback: '.$e->getMessage());

            return $empty;
        }
    }
}
