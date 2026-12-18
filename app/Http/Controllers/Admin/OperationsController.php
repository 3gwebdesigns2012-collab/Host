<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BlogPost;
use App\Models\Faq;
use App\Models\FraudReport;
use App\Models\Payout;
use App\Models\Permission;
use App\Models\RedirectRule;
use App\Models\Role;
use App\Models\SeoSetting;
use App\Models\Testimonial;
use App\Models\User;
use App\Support\HtmlSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Remitova admin operations: orders, billing, payouts, reports, fraud controls,
 * content management, SEO, access roles, audit logs, backups, health and feedback.
 */
class OperationsController extends Controller
{
    public function subscriptions(): View
    {
        $subscriptions = DB::table('remitova_orders as orders')
            ->leftJoin('users', 'users.id', '=', 'orders.user_id')
            ->leftJoin('services', 'services.id', '=', 'orders.service_id')
            ->leftJoin('service_packages', 'service_packages.id', '=', 'orders.package_id')
            ->select([
                'orders.*', 'users.name as client_name', 'users.organization_name',
                DB::raw('COALESCE(services.name, service_packages.name, \'Service order\') as service_name'),
            ])
            ->latest('orders.id')->paginate(25);

        return view('admin.ops.panel', ['title' => 'Service Orders', 'section' => 'subscriptions', 'subscriptions' => $subscriptions]);
    }

    public function transactions(): View
    {
        $payments = DB::table('remitova_transactions as transactions')
            ->leftJoin('users', 'users.id', '=', 'transactions.user_id')
            ->select(['transactions.*', 'users.name as client_name'])
            ->latest('transactions.id')->paginate(25);
        $paidByCurrency = DB::table('remitova_transactions')
            ->select('currency', DB::raw('SUM(amount) as total'))
            ->whereIn('status', ['paid', 'completed', 'succeeded'])
            ->groupBy('currency')->orderBy('currency')->get();

        return view('admin.ops.panel', ['title' => 'Service Transactions', 'section' => 'transactions', 'payments' => $payments, 'paidByCurrency' => $paidByCurrency]);
    }

    public function payouts(): View
    {
        $payouts = Payout::with('user')->latest('id')->paginate(20);

        return view('admin.ops.panel', ['title' => 'Partner Payouts (M-Pesa B2C)', 'section' => 'payouts', 'payouts' => $payouts]);
    }

    public function updatePayout(Request $request, int $id): RedirectResponse
    {
        $payout = Payout::query()->findOrFail($id);
        $data = $request->validate(['status' => 'required|in:approved,paid,rejected', 'notes' => 'nullable|string|max:500']);
        $payout->update([
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
            'processed_by' => auth()->id(),
            'processed_at' => now(),
        ]);
        AuditLog::record('payout.'.$data['status'], "Payout #{$payout->id} marked {$data['status']}", $payout);

        return back()->with('success', "Payout marked {$data['status']}.");
    }

    public function reports(): View
    {
        $count = static function (string $table, array $conditions = []): int {
            if (! \Illuminate\Support\Facades\Schema::hasTable($table)) {
                return 0;
            }
            $query = DB::table($table);
            foreach ($conditions as $column => $value) {
                $query->where($column, $value);
            }

            return $query->count();
        };

        $summary = [
            'clients' => User::query()->whereIn('role', [...User::CLIENT_ROLE_ALIASES, ...User::ORGANIZATION_ROLE_ALIASES])->count(),
            'service_orders' => $count('remitova_orders'),
            'open_orders' => $count('remitova_orders', ['status' => 'pending']),
            'active_services' => $count('remitova_service_instances', ['status' => 'active']),
            'invoices' => $count('remitova_invoices'),
            'open_tickets' => $count('remitova_tickets', ['status' => 'open']),
        ];

        $revenueByCurrency = collect();
        if (\Illuminate\Support\Facades\Schema::hasTable('remitova_transactions')) {
            $revenueByCurrency = DB::table('remitova_transactions')
                ->select('currency', DB::raw('SUM(amount) as total'))
                ->whereIn('status', ['paid', 'completed', 'succeeded'])
                ->groupBy('currency')->orderBy('currency')->get();
        }

        return view('admin.ops.panel', [
            'title' => 'Remitova Service Operations & Billing Reports',
            'section' => 'reports',
            'summary' => $summary,
            'revenueByCurrency' => $revenueByCurrency,
        ]);
    }

    public function fraud(): View
    {
        $reports = FraudReport::with(['reportedUser', 'reporter'])->latest('id')->paginate(20);

        return view('admin.ops.panel', ['title' => 'Anti-Fraud Command Center', 'section' => 'fraud', 'reports' => $reports]);
    }

    public function flaggedUsers(): View
    {
        $users = User::query()->where(static fn ($q) => $q->where('is_banned', true)->orWhereIn('status', ['suspended', 'banned']))->latest('id')->paginate(20);

        return view('admin.ops.panel', ['title' => 'Flagged / Suspended / Banned Users', 'section' => 'flagged_users', 'users' => $users]);
    }

    public function resolveFraud(Request $request, int $id): RedirectResponse
    {
        $report = FraudReport::query()->findOrFail($id);
        $data = $request->validate(['status' => 'required|in:reviewing,resolved,dismissed', 'admin_notes' => 'nullable|string|max:500']);
        $report->update([
            'status' => $data['status'],
            'admin_notes' => $data['admin_notes'] ?? null,
            'resolved_by' => auth()->id(),
            'resolved_at' => in_array($data['status'], ['resolved', 'dismissed'], true) ? now() : null,
        ]);
        AuditLog::record('fraud.updated', "Fraud report #{$report->id} set to {$data['status']}", $report);

        return back()->with('success', 'Fraud report updated.');
    }

    public function blogIndex(Request $request): View
    {
        $query = BlogPost::with('author');
        if ($request->filled('q')) {
            $like = '%'.addcslashes(trim((string) $request->q), '%_').'%';
            $query->where(static function ($q) use ($like): void {
                $q->where('title', 'like', $like)
                    ->orWhere('category', 'like', $like)
                    ->orWhere('meta_keywords', 'like', $like);
            });
        }
        if ($request->filled('category')) {
            $query->where('category', trim((string) $request->category));
        }
        $posts = $query->latest('id')->paginate(25)->withQueryString();
        $totalPosts = BlogPost::query()->count();
        $publishedPosts = BlogPost::query()->where('is_published', true)->count();
        $duplicateDrafts = \App\Support\BlogDuplicateDetector::hasColumn('duplicate_of_id')
            ? BlogPost::query()->whereNotNull('duplicate_of_id')->count()
            : 0;
        $pillars = \App\Support\EditorialBlogMatrix::PILLARS;
        $socialSummary = app(\App\Services\SocialAutopostService::class)->summary();

        return view('admin.blog.index', compact('posts', 'totalPosts', 'publishedPosts', 'duplicateDrafts', 'pillars', 'socialSummary'));
    }

    public function blogCreate(): View
    {
        return view('admin.blog.form', ['post' => new BlogPost(['is_published' => true, 'category' => 'Web Development'])]);
    }

    public function blogEdit(int $id): View
    {
        $post = BlogPost::query()->findOrFail($id);

        return view('admin.blog.form', compact('post'));
    }

    public function blogSave(Request $request, ?int $id = null): RedirectResponse
    {
        $post = $id ? BlogPost::query()->findOrFail($id) : new BlogPost;
        $data = $request->validate([
            'title' => 'required|string|max:191',
            'slug' => 'nullable|string|max:191|unique:blog_posts,slug,'.($post->id ?? 'NULL'),
            'category' => 'required|string|max:80',
            'tags' => 'nullable|string|max:500',
            'excerpt' => 'nullable|string|max:600',
            'featured_image' => 'nullable|string|max:255',
            'featured_image_file' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:5120',
            'og_image' => 'nullable|string|max:255',
            'og_image_file' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:5120',
            'content' => 'required|string',
            'meta_title' => 'nullable|string|max:191',
            'meta_description' => 'nullable|string|max:320',
            'meta_keywords' => 'nullable|string|max:500',
            'canonical_url' => 'nullable|url|max:255',
        ]);

        $slug = Str::slug(($data['slug'] ?? '') ?: $data['title']);
        $tagsArr = ! empty($data['tags']) ? array_values(array_filter(array_map('trim', explode(',', $data['tags'])))) : [];
        $cleanHtml = HtmlSanitizer::clean($data['content']);
        $brandName = \App\Support\SeoMetaResolver::safeBrandName();

        try {
            \App\Support\BlogGenerationGuard::assertFresh(
                $data['title'],
                $cleanHtml,
                $post->exists ? (int) $post->id : null,
                function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1,
            );
        } catch (\App\Support\BlogTooSimilarException $guard) {
            return back()->with('error', 'Blog generation rejected: '.$guard->getMessage());
        }

        $featuredPath = trim((string) ($data['featured_image'] ?? ''))
            ?: \App\Support\EditorialBlogMatrix::matchPhotoForTopic($data['title'], $data['category'], $post->featured_image);
        if ($request->hasFile('featured_image_file')) {
            $dir = public_path('uploads/blog');
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $file = $request->file('featured_image_file');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
            $safe = in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) ? $ext : 'jpg';
            $fname = 'blog-'.Str::slug(Str::limit($slug, 48, '')).'-'.date('YmdHis').'.'.$safe;
            $file->move($dir, $fname);
            $featuredPath = '/uploads/blog/'.$fname;
        }

        $ogPath = $request->boolean('reset_og_image')
            ? "/og/blog/{$slug}.jpg"
            : (trim((string) ($data['og_image'] ?? '')) ?: "/og/blog/{$slug}.jpg");
        if ($request->hasFile('og_image_file')) {
            $dir = public_path('uploads/blog/og');
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $file = $request->file('og_image_file');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
            $safe = in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) ? $ext : 'jpg';
            $fname = 'og-'.Str::slug(Str::limit($slug, 48, '')).'-'.date('YmdHis').'.'.$safe;
            $file->move($dir, $fname);
            $ogPath = '/uploads/blog/og/'.$fname;
        }

        $plainText = trim((string) preg_replace('/\s+/u', ' ', strip_tags($cleanHtml)));
        $excerpt = trim((string) ($data['excerpt'] ?? '')) ?: Str::limit($plainText, 190);
        $metaTitle = trim((string) ($data['meta_title'] ?? '')) ?: \App\Support\EditorialBlogMatrix::fitMetaTitle($data['title'], $brandName);
        $metaDesc = trim((string) ($data['meta_description'] ?? '')) ?: \App\Support\EditorialBlogMatrix::fitMetaDescription($excerpt);

        $requestedPublish = $request->boolean('is_published');

        $post->fill([
            'author_id' => $post->author_id ?? auth()->id(),
            'title' => $data['title'],
            'slug' => $slug,
            'category' => $data['category'],
            'category_slug' => Str::slug($data['category']),
            'tags' => $tagsArr,
            'excerpt' => $excerpt,
            'featured_image' => $featuredPath,
            'og_image' => $ogPath,
            'content' => $cleanHtml,
            'meta_title' => $metaTitle,
            'meta_description' => $metaDesc,
            'meta_keywords' => ($data['meta_keywords'] ?? '') ?: ($tagsArr !== [] ? strtolower(implode(', ', $tagsArr).', '.$brandName) : null),
            'canonical_url' => $data['canonical_url'] ?? null,
            'is_published' => $requestedPublish,
            'is_featured' => $request->boolean('is_featured'),
            'published_at' => $requestedPublish ? ($post->published_at ?? now()) : null,
            'reading_time_minutes' => max(1, (int) ceil(str_word_count($plainText) / 190)),
        ])->save();

        $tid = function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1;
        Cache::forget("blog.categories.t{$tid}");
        Cache::forget('seo.sitemap.xml');

        if ($requestedPublish && ! $post->is_published && $post->duplicateMatch !== null) {
            $reason = \App\Support\BlogDuplicateDetector::formatReason($post->duplicateMatch);
            AuditLog::record('blog.duplicate_blocked', "Blocked duplicate publish for '{$post->title}' (matched #{$post->duplicateMatch['id']})", $post);

            return redirect()->route('admin.blog.index')->with('warning', "Saved '{$post->title}' as DRAFT (not published): {$reason}");
        }

        AuditLog::record($id ? 'blog.updated' : 'blog.created', "Saved blog post '{$post->title}'", $post);

        $socialNote = '';
        $allowAutopost = $request->has('autopost_social_present') ? $request->boolean('autopost_social') : true;
        if ($post->is_published && $allowAutopost) {
            try {
                $sp = app(\App\Services\SocialAutopostService::class)->handleSingleBlogPublished($post, true);
                if ($sp['sent'] > 0) {
                    $socialNote = " Auto-posted to {$sp['sent']} social platform(s)"
                        .($sp['queued'] > $sp['sent'] ? " ({$sp['queued']} queued)." : '.');
                } elseif ($sp['queued'] > 0) {
                    $socialNote = " Queued for {$sp['queued']} social autopost channel(s).";
                }
            } catch (\Throwable) {
                // Never break blog saving if an external social endpoint throws
            }
        }

        return redirect()->route('admin.blog.index')->with('success', "Blog article '{$post->title}' saved & caches cleared!{$socialNote}");
    }

    public function blogGenerateBulk(Request $request): RedirectResponse
    {
        return redirect()->route('admin.blog.index')
            ->with('error', 'Bulk legacy article generation is disabled. Publish reviewed IT-services articles through the Remitova newsroom.');
    }

    public function blogDeduplicate(Request $request): RedirectResponse
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }

        $tid = function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : null;
        $rewrite = false; // Do not regenerate or rewrite legacy copy during duplicate cleanup.

        $stats = \App\Support\BlogDuplicateDetector::cleanDuplicates(
            tenantId: $tid,
            rewriteLegacy: $rewrite,
            dryRun: false,
        );

        if ($tid !== null) {
            Cache::forget("blog.categories.t{$tid}");
        }
        Cache::forget('seo.sitemap.xml');
        AuditLog::record(
            'blog.deduplicated',
            "Scanned {$stats['scanned']} posts: archived {$stats['rewritten']} legacy articles, unpublished {$stats['unpublished']} duplicates, backfilled {$stats['fingerprinted']} hashes."
        );

        return redirect()->route('admin.blog.index')->with(
            'success',
            "Duplicate scan complete ({$stats['scanned']} posts scanned): {$stats['unpublished']} duplicate posts unpublished, {$stats['fingerprinted']} fingerprints updated. Legacy copy was not rewritten."
        );
    }

    public function seo(): View
    {
        $seoSettings = SeoSetting::query()->orderBy('key')->get();
        $redirects = RedirectRule::query()->latest('id')->limit(30)->get();

        return view('admin.ops.panel', ['title' => 'SEO Meta, Sitemaps & 301 Redirects', 'section' => 'seo', 'seoSettings' => $seoSettings, 'redirects' => $redirects]);
    }

    public function storeRedirect(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'source_path' => 'required|string|max:255',
            'target_url' => 'required|string|max:500',
            'status_code' => 'required|in:301,302',
        ]);
        $src = '/'.ltrim(trim($data['source_path']), '/');
        RedirectRule::query()->updateOrCreate(['source_path' => $src], [
            'target_url' => trim($data['target_url']),
            'status_code' => (int) $data['status_code'],
            'is_active' => true,
        ]);

        return back()->with('success', "Redirect {$src} → {$data['target_url']} saved.");
    }

    public function destroyRedirect(int $id): RedirectResponse
    {
        RedirectRule::query()->where('id', $id)->delete();

        return back()->with('success', 'Redirect rule deleted.');
    }

    public function roles(): View
    {
        $roles = Role::with('permissions')->get();

        return view('admin.ops.panel', ['title' => 'Access Roles', 'section' => 'roles', 'roles' => $roles]);
    }

    public function permissions(): View
    {
        $permissions = Permission::query()->orderBy('group')->get()->groupBy('group');
        $roles = Role::with('permissions')->get();

        return view('admin.ops.panel', ['title' => 'Permission Matrix', 'section' => 'permissions', 'permissions' => $permissions, 'roles' => $roles]);
    }

    public function auditLogs(): View
    {
        $logs = AuditLog::with('user:id,name,email')->latest('id')->paginate(30);

        return view('admin.ops.panel', ['title' => 'Immutable Security Audit Logs', 'section' => 'audit_logs', 'logs' => $logs]);
    }

    public function backups(): View
    {
        $tables = ['users', 'services', 'service_packages', 'remitova_orders', 'remitova_invoices', 'remitova_tickets', 'remitova_project_briefs', 'transactions', 'sms_logs', 'cms_pages', 'blog_posts', 'settings'];
        $counts = [];
        foreach ($tables as $t) {
            try {
                $counts[$t] = DB::table($t)->count();
            } catch (\Throwable) {
                $counts[$t] = 0;
            }
        }

        return view('admin.ops.panel', ['title' => 'Database Backups & Export', 'section' => 'backups', 'counts' => $counts]);
    }

    public function downloadBackup(): StreamedResponse
    {
        AuditLog::record('system.backup_export', 'Admin downloaded a Remitova platform content snapshot.');

        return response()->streamDownload(static function (): void {
            echo json_encode([
                'generated_at' => now()->toIso8601String(),
                'app_url' => config('app.url'),
                'cms_pages' => DB::table('cms_pages')->get(),
                'faqs' => DB::table('faqs')->get(),
                'testimonials' => DB::table('testimonials')->get(),
                'redirects' => DB::table('redirects')->get(),
            ], JSON_PRETTY_PRINT);
        }, 'remitova-platform-backup-'.now()->format('Ymd-His').'.json', ['Content-Type' => 'application/json']);
    }

    public function systemHealth(\App\Services\DeploymentUpgradeService $upgradeService): View
    {
        $tableAudit = $upgradeService->auditTables();
        $okCount = collect($tableAudit)->where('status', 'ok')->count();
        $needsSyncCount = count($tableAudit) - $okCount;

        $checks = [
            'PHP Version' => PHP_VERSION,
            'Laravel Version' => app()->version(),
            'Database Driver' => DB::getDriverName(),
            'Installed Lock' => file_exists(storage_path('installed.lock')) ? 'LOCKED (auto-migrate active)' : 'Not locked (CLI/dev mode)',
            'Deploy Hash (Migrations + Seeders)' => substr(\App\Services\DeploymentUpgradeService::computeMigrationsHash(), 0, 12),
            'Core Reference Tables Healthy' => "{$okCount} / ".count($tableAudit)." OK".($needsSyncCount > 0 ? " ({$needsSyncCount} need sync)" : ''),
            'Migration Files' => (string) count(glob(database_path('migrations/*.php')) ?: []),
            'Seeder Classes' => (string) count(glob(database_path('seeders/*.php')) ?: []),
            'Cache Store' => (string) config('cache.default'),
            'Session Driver' => (string) config('session.driver'),
            'Storage Writable' => is_writable(storage_path()) ? 'Yes' : 'No',
            'Memory Limit' => (string) ini_get('memory_limit'),
            'Timezone' => (string) config('app.timezone'),
        ];

        return view('admin.ops.panel', [
            'title' => 'System Health, Table Audit & One-Click Sync',
            'section' => 'health',
            'checks' => $checks,
            'tableAudit' => $tableAudit,
            'okCount' => $okCount,
            'needsSyncCount' => $needsSyncCount,
        ]);
    }

    public function syncAllReferenceData(\App\Services\DeploymentUpgradeService $upgradeService): RedirectResponse
    {
        @set_time_limit(300);
        $result = $upgradeService->syncAll(false);
        $ranCount = count($result['ran']);
        $errCount = count($result['errors']);

        AuditLog::record(
            'system.reference_sync',
            "Synced {$ranCount} core seeders (errors: {$errCount}): ".implode(', ', $result['ran'])
        );

        $msg = $ranCount > 0
            ? "Synced {$ranCount} missing/partial core seeders cleanly (existing admin keys & edits preserved): ".implode(', ', array_slice($result['ran'], 0, 8)).($ranCount > 8 ? '…' : '').'.'
            : 'All migrations and Remitova core reference data are already up to date.';

        if ($errCount > 0) {
            return back()->with('warning', $msg." ({$errCount} warnings logged to laravel.log)");
        }

        return back()->with('success', $msg);
    }

    public function clearCaches(): RedirectResponse
    {
        Artisan::call('optimize:clear');
        AuditLog::record('system.cache_cleared', 'Cleared config, route, view & application caches');

        return back()->with('success', 'All Laravel application caches cleared.');
    }

    public function faqs(): View
    {
        $faqs = Faq::query()->orderBy('category')->orderBy('sort_order')->paginate(25);

        return view('admin.ops.panel', ['title' => 'FAQ Manager (100+)', 'section' => 'faqs', 'faqs' => $faqs]);
    }

    public function storeFaq(Request $request): RedirectResponse
    {
        $data = $request->validate(['category' => 'required|string|max:48', 'question' => 'required|string|max:500', 'answer' => 'required|string']);
        Faq::query()->create([...$data, 'is_published' => true]);

        return back()->with('success', 'FAQ added.');
    }

    public function destroyFaq(int $id): RedirectResponse
    {
        Faq::query()->where('id', $id)->delete();

        return back()->with('success', 'FAQ removed.');
    }

    public function testimonials(): View
    {
        $testimonials = Testimonial::query()->orderBy('sort_order')->paginate(20);

        return view('admin.ops.panel', ['title' => 'Testimonials Manager (30+)', 'section' => 'testimonials', 'testimonials' => $testimonials]);
    }
}
