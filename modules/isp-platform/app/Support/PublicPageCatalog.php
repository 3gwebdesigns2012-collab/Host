<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

final class PublicPageCatalog
{
    public const BLOG_PAGE_SIZE = 12;
    public const ADMIN_PAGE_SIZE = 50;
    public const BLOG_TARGET = 1_000_000;
    public const BLOG_SEED_BATCH_SIZE = 10_100;
    public const BLOG_SEED_MAX_BATCH_SIZE = 10_100;
    public const BLOG_ADMIN_GENERATION_BATCH_SIZE = 2_000;
    public const BLOG_SIMILARITY_THRESHOLD = 0.90;
    public const BLOG_SIMILARITY_SCAN_LIMIT = 10_100;
    // One million blog rows plus evergreen public pages and a small operational headroom.
    public const MAX_RECORDS = 1_050_000;
    public const NAVIGATION_LIMIT = 20;

    /** Slugs owned by fixed, auth, API, billing, portal, asset, or CMS routes. */
    private const RESERVED = [
        'services', 'packages', 'pricing', 'features', 'billing', 'about', 'contact', 'faq', 'support',
        'privacy', 'terms', 'login', 'forgot-password', 'reset-password', 'register', 'verify', 'dashboard',
        'admin', 'status', 'kb', 'changelog', 'blog', 'trust-center', 'privacy-center', 'investor',
        'api', 'storage', 'assets', 'branding', 'connect', 'hotspot', 'invoices', 'reseller', 'client',
        'public', 'portal', 'email', 'sitemap', 'sitemap.xml', 'feed', 'robots.txt', 'favicon.ico', 'admin-manifest.webmanifest',
        'security', 'mfa', 'recover-2fa', 'auth', 'platform', 'webhooks', 'router-heartbeat', 'mpesa', 'otp', 'radius',
    ];

    public static function validSlug(string $slug): bool
    {
        return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) === 1
            && !in_array($slug, self::RESERVED, true);
    }

    /** Published editorial pages that the admin chose to show in public navigation. */
    public static function navigation(): array
    {
        try {
            return DB::table('site_pages')
                ->where('published', true)
                ->where('is_blog_post', false)
                ->where('show_in_nav', true)
                ->orderBy('sort_order')
                ->orderBy('title')
                ->limit(self::NAVIGATION_LIMIT)
                ->get(['slug', 'title', 'nav_label'])
                ->map(static fn ($row) => [
                    'slug' => (string)$row->slug,
                    'label' => (string)($row->nav_label ?: $row->title),
                ])->all();
        } catch (Throwable) {
            return [];
        }
    }
}
