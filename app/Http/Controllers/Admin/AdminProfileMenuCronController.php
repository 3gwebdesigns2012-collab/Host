<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CronJobLog;
use App\Models\NavigationMenuItem;
use App\Models\Setting;
use App\Services\AvatarUploadService;
use Database\Seeders\NavigationMenuSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Admin Detailed Profile + Avatar, Editable Header/Drawer Menu Manager,
 * Hosting Cron Jobs Copy Console (with live runner & web token trigger) & Cache Optimizer.
 */
class AdminProfileMenuCronController extends Controller
{
    public function profile(Request $request): View
    {
        return view('admin.profile', [
            'user' => $request->user(),
            'counties' => config('kenya.counties', []),
        ]);
    }

    public function updateProfile(Request $request, AvatarUploadService $avatars): RedirectResponse
    {
        if ($phpErr = AvatarUploadService::rawPhpUploadError('avatar')) {
            return back()->withErrors(['avatar' => $phpErr])->withInput();
        }
        $user = $request->user();
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:191|unique:users,email,'.$user->id,
            'phone' => 'nullable|string|max:32',
            'whatsapp_number' => 'nullable|string|max:32',
            'id_type' => 'nullable|in:national_id,passport',
            'id_number' => 'nullable|string|max:64',
            'county' => 'nullable|string|max:80',
            'town' => 'nullable|string|max:120',
            'address' => 'nullable|string|max:255',
            'bio' => 'nullable|string|max:2000',
            'preferred_currency' => 'nullable|in:KES,USD,EUR,GBP,AED',
            'preferred_locale' => 'nullable|in:en,sw',
            'avatar' => 'nullable|file|max:15360',
            'remove_avatar' => 'nullable|boolean',
            'current_password' => 'nullable|string',
            'new_password' => 'nullable|string|min:8|confirmed',
        ]);

        if ($request->hasFile('avatar')) {
            $file = $request->file('avatar');
            if (! AvatarUploadService::validateExtension($file)) {
                return back()->withErrors(['avatar' => 'Profile image must be JPG, JPEG, PNG, WEBP, or GIF.'])->withInput();
            }
            $data['avatar'] = $avatars->store($user, $file);
        } else {
            unset($data['avatar']);
            if ($request->boolean('remove_avatar')) {
                $avatars->deleteLocal($user->avatar);
                $data['avatar'] = null;
            }
        }

        if (! empty($data['new_password'])) {
            if (empty($data['current_password']) || ! Hash::check($data['current_password'], $user->password)) {
                return back()->withErrors(['current_password' => 'Current password does not match.'])->withInput();
            }
            $data['password'] = Hash::make($data['new_password']);
        }

        unset($data['current_password'], $data['new_password'], $data['remove_avatar']);
        $data['email'] = strtolower($data['email']);

        $user->update($data);
        AuditLog::record('admin.profile.updated', 'Admin updated own profile details', $user);

        return back()->with('success', 'Your admin profile has been updated successfully.');
    }

    public function menus(): View
    {
        if (NavigationMenuItem::query()->count() === 0) {
            (new NavigationMenuSeeder())->run();
        }

        $headerItems = NavigationMenuItem::query()->where('location', 'header')->orderBy('sort_order')->orderBy('id')->get();
        $drawerItems = NavigationMenuItem::query()->where('location', 'drawer')->orderBy('sort_order')->orderBy('id')->get();

        return view('admin.menus.index', compact('headerItems', 'drawerItems'));
    }

    public function storeMenu(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'location' => 'required|in:header,drawer,footer',
            'group_label' => 'nullable|string|max:64',
            'label' => 'required|string|max:80',
            'icon' => 'nullable|string|max:24',
            'url' => 'required|string|max:255',
            'route_name' => 'nullable|string|max:100',
            'badge' => 'nullable|string|max:24',
            'badge_color' => 'nullable|in:emerald,red,amber,sky,slate',
            'visibility' => 'required|in:all,guest,auth,organization,dealer,admin',
            'open_in_new_tab' => 'nullable|boolean',
        ]);

        $data['visibility'] = $data['visibility'] === 'dealer' ? 'organization' : $data['visibility'];
        $maxOrder = (int) NavigationMenuItem::query()->where('location', $data['location'])->max('sort_order');
        $item = NavigationMenuItem::query()->create(array_merge($data, [
            'badge_color' => ($data['badge_color'] ?? '') ?: 'emerald',
            'sort_order' => $maxOrder + 1,
            'is_active' => true,
            'open_in_new_tab' => $request->boolean('open_in_new_tab'),
        ]));

        NavigationMenuItem::clearCache();
        AuditLog::record('menu.created', "Added menu item {$item->label} ({$item->location})", $item);

        return back()->with('success', "Menu item \"{$item->label}\" added to {$item->location} navigation.");
    }

    public function saveMenuOrder(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'items' => 'required|array',
            'items.*.id' => 'required|integer|exists:navigation_menu_items,id',
            'items.*.label' => 'required|string|max:80',
            'items.*.icon' => 'nullable|string|max:24',
            'items.*.url' => 'required|string|max:255',
            'items.*.group_label' => 'nullable|string|max:64',
            'items.*.location' => 'required|in:header,drawer,footer',
            'items.*.visibility' => 'required|in:all,guest,auth,organization,dealer,admin',
            'items.*.badge' => 'nullable|string|max:24',
            'items.*.sort_order' => 'required|integer|min:0|max:9999',
            'items.*.is_active' => 'nullable',
            'items.*.open_in_new_tab' => 'nullable',
        ]);

        foreach ($data['items'] as $row) {
            NavigationMenuItem::query()->where('id', (int) $row['id'])->update([
                'label' => trim((string) $row['label']),
                'icon' => isset($row['icon']) ? trim((string) $row['icon']) : null,
                'url' => trim((string) $row['url']),
                'group_label' => isset($row['group_label']) && trim((string) $row['group_label']) !== '' ? trim((string) $row['group_label']) : null,
                'location' => $row['location'],
                'visibility' => $row['visibility'] === 'dealer' ? 'organization' : $row['visibility'],
                'badge' => isset($row['badge']) && trim((string) $row['badge']) !== '' ? trim((string) $row['badge']) : null,
                'sort_order' => (int) $row['sort_order'],
                'is_active' => ! empty($row['is_active']),
                'open_in_new_tab' => ! empty($row['open_in_new_tab']),
            ]);
        }

        NavigationMenuItem::clearCache();
        AuditLog::record('menu.reordered', 'Updated navigation menu layout & sort order');

        return back()->with('success', 'Navigation menu order & settings saved and cache refreshed.');
    }

    public function deleteMenu(NavigationMenuItem $item): RedirectResponse
    {
        $label = $item->label;
        $item->delete();
        NavigationMenuItem::clearCache();
        AuditLog::record('menu.deleted', "Deleted menu item {$label}");

        return back()->with('success', "Deleted menu item \"{$label}\".");
    }

    public function syncMissingMenus(): RedirectResponse
    {
        $before = NavigationMenuItem::query()->count();
        (new NavigationMenuSeeder())->run();
        $after = NavigationMenuItem::query()->count();
        NavigationMenuItem::clearCache();
        $added = max(0, $after - $before);
        AuditLog::record('menu.synced', "Synced missing default navigation items (+{$added})");

        return back()->with('success', $added > 0 ? "Added {$added} missing default menu link(s) while preserving your existing layout." : 'All default menu links are already present.');
    }

    public function resetMenus(): RedirectResponse
    {
        NavigationMenuItem::query()->delete();
        (new NavigationMenuSeeder())->run();
        NavigationMenuItem::clearCache();
        AuditLog::record('menu.reset', 'Reset header & drawer menus to defaults');

        return back()->with('success', 'Default header & left drawer menus restored.');
    }

    public function cronJobs(): View
    {
        $token = (string) Setting::getValue('cron.http_token', '');
        if ($token === '') {
            $token = Str::random(40);
            Setting::setValue('cron.http_token', $token, 'system', 'string', false, 'HTTP Cron Trigger Token');
        }

        $basePath = base_path();
        $phpBin = PHP_BINARY ?: '/usr/bin/php';
        if (str_contains($phpBin, 'fpm') || str_contains($phpBin, 'cgi')) {
            $phpBin = '/usr/bin/php8.3';
        }
        $webCronUrl = url('/cron/run/'.$token);

        $catalog = $this->cronCatalog($basePath, $phpBin, $webCronUrl);
        $logs = CronJobLog::query()->get()->keyBy('job_key');

        return view('admin.system.cron-jobs', compact(
            'basePath',
            'phpBin',
            'token',
            'webCronUrl',
            'catalog',
            'logs'
        ));
    }

    public function runCronJob(Request $request): RedirectResponse
    {
        $key = (string) $request->validate(['job_key' => 'required|string|max:60'])['job_key'];
        $map = [
            'scheduler' => ['schedule:run', []],
            'admin_users_expire' => ['kad:admin-users-expire-pending', []],
            'sales_agents_approve' => ['kad:sales-agents-auto-approve', []],
            'drafts_prune' => ['kad:drafts-prune', []],
            'social_autopost' => ['kad:social-autopost-run', []],
            'queue_sweep' => ['queue:work', ['--stop-when-empty' => true, '--tries' => 3, '--timeout' => 30]],
            'cache_optimize' => ['optimize:clear', []],
        ];

        if (! isset($map[$key])) {
            return back()->with('error', 'Unknown or disallowed cron job key.');
        }

        [$cmd, $params] = $map[$key];
        $t0 = microtime(true);
        try {
            Artisan::call($cmd, $params);
            $out = trim(Artisan::output()) ?: 'Completed with no console output.';
            CronJobLog::recordRun($key, "php artisan {$cmd}", true, (int) ((microtime(true) - $t0) * 1000), $out);
            AuditLog::record('cron.manual_run', "Executed cron job {$key} ({$cmd})");

            return back()->with('success', "Executed `php artisan {$cmd}`: ".Str::limit($out, 220));
        } catch (Throwable $e) {
            CronJobLog::recordRun($key, "php artisan {$cmd}", false, (int) ((microtime(true) - $t0) * 1000), $e->getMessage());

            return back()->with('error', "Cron job `{$cmd}` failed: ".$e->getMessage());
        }
    }

    public function rotateCronToken(): RedirectResponse
    {
        $newToken = Str::random(40);
        Setting::setValue('cron.http_token', $newToken, 'system', 'string', false, 'HTTP Cron Trigger Token');
        AuditLog::record('cron.token_rotated', 'Rotated HTTP cron trigger secret token');

        return back()->with('success', 'Cron HTTP token rotated. Update your hosting curl/wget job with the new URL.');
    }

    public function publicCronTrigger(string $token): JsonResponse
    {
        $expected = (string) Setting::getValue('cron.http_token', '');
        if ($expected === '' || ! hash_equals($expected, $token)) {
            return response()->json(['ok' => false, 'error' => 'Invalid cron token.'], 403);
        }

        $t0 = microtime(true);
        Artisan::call('schedule:run');
        $out = trim(Artisan::output()) ?: 'No scheduled commands were ready to run.';
        $ms = (int) ((microtime(true) - $t0) * 1000);
        CronJobLog::recordRun('http_scheduler', 'GET /cron/run/{token}', true, $ms, $out);

        return response()->json([
            'ok' => true,
            'executed_at' => now()->toIso8601String(),
            'duration_ms' => $ms,
            'output' => Str::limit($out, 500),
        ]);
    }

    public function optimizeCaches(): RedirectResponse
    {
        Setting::clearCache();
        NavigationMenuItem::clearCache();
        $tid = function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1;
        Cache::forget("tenant:{$tid}:home.featured_services");
        Cache::forget("tenant:{$tid}:home.reviews");
        Cache::forget("tenant:{$tid}:home.blog_posts");
        Cache::forget("tenant:{$tid}:feed.google_shopping_xml");
        Cache::forget("tenant:{$tid}:active_code_snippets_v1");
        Cache::forget("tenant:{$tid}:seo_cfg_v1");
        Cache::forget("tenant:{$tid}:kad_admin_dashboard_kpis_v1");
        Cache::forget('kad_footer_cms_pages_v1');
        Cache::forget('kad_active_code_snippets_v1');
        Cache::forget('kad_admin_portal_charts_v1');
        Cache::forget('kad_admin_dashboard_kpis_v1');
        Cache::forget('kad_online_users_count_5');
        AuditLog::record('system.cache_cleared', 'Refreshed application & query caches');

        return back()->with('success', 'Settings, menu, snippet & analytics query caches refreshed cleanly.');
    }

    /** @return list<array<string, mixed>> */
    private function cronCatalog(string $basePath, string $phpBin, string $webCronUrl): array
    {
        return [
            [
                'key' => 'scheduler',
                'title' => 'Master Laravel Scheduler (RECOMMENDED — runs all tasks below automatically)',
                'schedule' => '* * * * *',
                'frequency' => 'Every 1 minute',
                'category' => 'Primary',
                'can_run' => true,
                'command' => "* * * * * cd {$basePath} && {$phpBin} artisan schedule:run >> /dev/null 2>&1",
                'hostinger' => "{$phpBin} {$basePath}/artisan schedule:run",
                'description' => 'Single master cron entry recommended for Hostinger hPanel, cPanel, Plesk & VPS. Dispatches every scheduled job below on time without overlap.',
            ],
            [
                'key' => 'http_scheduler',
                'title' => 'HTTP / Shared-Hosting Web Cron (cURL Fallback)',
                'schedule' => '* * * * *',
                'frequency' => 'Every 1–5 minutes',
                'category' => 'Primary',
                'can_run' => false,
                'command' => "* * * * * curl -fsS \"{$webCronUrl}\" > /dev/null 2>&1",
                'hostinger' => "curl -fsS \"{$webCronUrl}\"",
                'description' => 'Use this if your shared hosting panel only allows URL pings or blocks PHP CLI binaries.',
            ],
            [
                'key' => 'queue_sweep',
                'title' => 'Background Queue Worker Sweep (Emails, SMS, AI & Webhooks)',
                'schedule' => '* * * * *',
                'frequency' => 'Every 1 minute',
                'category' => 'Queues',
                'can_run' => true,
                'command' => "* * * * * cd {$basePath} && {$phpBin} artisan queue:work --stop-when-empty --tries=3 --timeout=60 >> {$basePath}/storage/logs/queue.log 2>&1",
                'hostinger' => "{$phpBin} {$basePath}/artisan queue:work --stop-when-empty --tries=3 --timeout=60",
                'description' => 'Processes queued notification emails, bulk SMS batches, service integrations & webhook retries without needing Supervisor.',
            ],



            [
                'key' => 'admin_users_expire',
                'title' => 'Expire Pending Admin-Created User Invitations (Default 30 Days)',
                'schedule' => '0 3 * * *',
                'frequency' => 'Daily at 03:00 UTC',
                'category' => 'Users & Access',
                'can_run' => true,
                'command' => "0 3 * * * cd {$basePath} && {$phpBin} artisan kad:admin-users-expire-pending >> {$basePath}/storage/logs/admin-users-expire.log 2>&1",
                'hostinger' => "{$phpBin} {$basePath}/artisan kad:admin-users-expire-pending",
                'description' => 'Marks unactivated admin-created user invitations as expired after their configured activation window elapses without first sign-in.',
            ],
            [
                'key' => 'sales_agents_approve',
                'title' => 'Auto-Approve Mature Service Referral Commissions (7-Day Hold)',
                'schedule' => '0 5 * * *',
                'frequency' => 'Daily at 05:00 UTC',
                'category' => 'Referral Partners & Payouts',
                'can_run' => true,
                'command' => "0 5 * * * cd {$basePath} && {$phpBin} artisan kad:sales-agents-auto-approve >> {$basePath}/storage/logs/sales-agents-approve.log 2>&1",
                'hostinger' => "{$phpBin} {$basePath}/artisan kad:sales-agents-auto-approve",
                'description' => 'Moves mature pending service-referral commissions (past the configured hold window) into approved balance for administrator review and payout through the configured gateway.',
            ],

            [
                'key' => 'drafts_prune',
                'title' => 'Prune Expired Auto-Save Form Drafts (> 24h)',
                'schedule' => '0 * * * *',
                'frequency' => 'Hourly',
                'category' => 'Maintenance',
                'can_run' => true,
                'command' => "0 * * * * cd {$basePath} && {$phpBin} artisan kad:drafts-prune >> /dev/null 2>&1",
                'hostinger' => "{$phpBin} {$basePath}/artisan kad:drafts-prune",
                'description' => 'Keeps `form_drafts` lean by removing expired anonymous & user drafts.',
            ],

            [
                'key' => 'social_autopost',
                'title' => 'Blog Social Autopost Queue Dispatcher (28 Platforms)',
                'schedule' => '*/15 * * * *',
                'frequency' => 'Every 15 minutes',
                'category' => 'Growth & SEO',
                'can_run' => true,
                'command' => "*/15 * * * * cd {$basePath} && {$phpBin} artisan kad:social-autopost-run >> {$basePath}/storage/logs/social-autopost.log 2>&1",
                'hostinger' => "{$phpBin} {$basePath}/artisan kad:social-autopost-run",
                'description' => 'Dispatches queued published blog articles to Facebook, Tumblr, Telegram, Bluesky, X, LinkedIn, Mastodon & webhook bridges respecting configured daily & cooldown limits.',
            ],
            [
                'key' => 'auto_upgrade',
                'title' => 'Safe Idempotent Auto-Upgrade Check',
                'schedule' => '30 2 * * *',
                'frequency' => 'Daily at 02:30',
                'category' => 'System',
                'can_run' => false,
                'command' => "30 2 * * * cd {$basePath} && {$phpBin} artisan app:auto-upgrade >> {$basePath}/storage/logs/upgrade.log 2>&1",
                'hostinger' => "{$phpBin} {$basePath}/artisan app:auto-upgrade",
                'description' => 'Checks for pending safe migrations and empty reference seed tables.',
            ],
            [
                'key' => 'cache_optimize',
                'title' => 'Clear & Refresh Stale Application Caches',
                'schedule' => '0 4 * * 0',
                'frequency' => 'Weekly (Sun 04:00)',
                'category' => 'Maintenance',
                'can_run' => true,
                'command' => "0 4 * * 0 cd {$basePath} && {$phpBin} artisan optimize:clear && {$phpBin} artisan config:cache && {$phpBin} artisan route:cache && {$phpBin} artisan view:cache >> /dev/null 2>&1",
                'hostinger' => "{$phpBin} {$basePath}/artisan optimize:clear",
                'description' => 'Warms Laravel config, route & compiled Blade view caches for maximum speed.',
            ],
        ];
    }
}
