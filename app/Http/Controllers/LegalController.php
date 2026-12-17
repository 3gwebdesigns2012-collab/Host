<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\BlogPost;
use App\Models\NavigationMenuItem;
use App\Models\CmsPage;
use App\Models\ServiceCategory;
use App\Models\Setting;
use Illuminate\Http\Response;
use Illuminate\View\View;

class LegalController extends Controller
{
    public function privacy(): View
    {
        return view('legal.privacy', ['page' => CmsPage::forKey('privacy-policy')]);
    }

    public function terms(): View
    {
        return view('legal.terms', ['page' => CmsPage::forKey('terms-of-service')]);
    }

    public function cookies(): View
    {
        return view('legal.cookies', ['page' => CmsPage::forKey('cookie-policy')]);
    }

    public function sitemap(): View
    {
        $serviceCategories = ServiceCategory::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
        $navigation = NavigationMenuItem::forLocation('footer', auth()->user());
        $customPages = CmsPage::query()->where('is_published', true)->orderBy('sort_order')->get();
        $recentPosts = BlogPost::query()->published()->remitovaVisible()->latest('published_at')->limit(12)->get(['title', 'slug']);

        return view('legal.sitemap', compact('serviceCategories', 'navigation', 'customPages', 'recentPosts'));
    }

    public function showCmsPage(string $keyOrSlug): View
    {
        $page = CmsPage::query()
            ->where('is_published', true)
            ->where(static fn ($q) => $q->where('page_key', $keyOrSlug)->orWhere('slug', $keyOrSlug))
            ->firstOrFail();

        return view('pages.show', compact('page'));
    }

    public function offline(): View
    {
        return view('offline');
    }

    public function robots(): Response
    {
        $base = \App\Support\SiteUrl::baseUrl();
        $default = "User-agent: *\nAllow: /\nDisallow: /admin/\nDisallow: /account/\nDisallow: /portal/\nDisallow: /install\n\nSitemap: {$base}/sitemap.xml\n";
        $raw = (string) Setting::getValue('seo.robots_txt', $default);
        $content = \App\Support\SiteUrl::expandPlaceholders($raw, $base, true);

        return response($content, 200)->header('Content-Type', 'text/plain; charset=UTF-8');
    }

}
