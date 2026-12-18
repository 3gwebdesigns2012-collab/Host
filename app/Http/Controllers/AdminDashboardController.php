<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\BlogPost;
use App\Models\SeoSetting;
use App\Models\User;
use App\Support\HtmlSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    // --- User Management ---
    public function toggleVerifyUser(User $user): RedirectResponse
    {
        $user->update(['is_verified' => ! $user->is_verified]);
        $state = $user->is_verified ? 'verified' : 'unverified';
        return back()->with('success', "{$user->name} marked as {$state}.");
    }

    public function toggleBanUser(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'You cannot suspend your own super admin account.');
        }

        $user->update(['is_banned' => ! $user->is_banned]);
        $state = $user->is_banned ? 'suspended' : 'reinstated';
        return back()->with('success', "{$user->name} has been {$state}.");
    }

    // --- SEO Settings ---
    public function updateSeo(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'key' => 'required|string|max:60',
            'label' => 'required|string|max:120',
            'meta_title' => 'required|string|max:180',
            'meta_description' => 'required|string|max:320',
            'meta_keywords' => 'nullable|string|max:255',
            'robots' => 'nullable|string|max:60',
        ]);

        $seoKey = Str::slug($validated['key'], '.');
        $cleanTitle = HtmlSanitizer::plain($validated['meta_title']);
        $cleanDesc = HtmlSanitizer::plain($validated['meta_description']);
        SeoSetting::updateOrCreate(
            ['key' => $seoKey],
            [
                'label' => HtmlSanitizer::plain($validated['label']),
                'meta_title' => $cleanTitle,
                'meta_description' => $cleanDesc,
                'og_title' => $cleanTitle,
                'og_description' => $cleanDesc,
                'meta_keywords' => HtmlSanitizer::plain($validated['meta_keywords'] ?? ''),
                'robots' => HtmlSanitizer::plain($validated['robots'] ?? 'index, follow'),
            ]
        );

        if ($seoKey === 'home') {
            \App\Support\SeoMetaResolver::syncSavedMeta($cleanTitle, $cleanDesc, null, false, auth()->id(), $cleanTitle, $cleanDesc);
        } else {
            \App\Support\SeoMetaResolver::forgetCaches();
        }

        return back()->with('success', 'SEO meta settings saved and sitemap cache refreshed.');
    }

    // --- Blog / CMS CRUD ---
    public function storeBlogPost(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:200',
            'category' => 'required|string|max:80',
            'excerpt' => 'nullable|string|max:400',
            'content' => 'required|string',
            'featured_image' => 'nullable|string|max:255',
            'meta_title' => 'nullable|string|max:180',
            'meta_description' => 'nullable|string|max:320',
            'is_published' => 'nullable|boolean',
        ]);

        $slug = Str::slug($validated['title']);
        if (BlogPost::where('slug', $slug)->exists()) {
            $slug .= '-' . time();
        }

        $isPublished = (bool) $request->boolean('is_published', true);

        try {
            \App\Support\BlogGenerationGuard::assertFresh(
                $validated['title'],
                HtmlSanitizer::clean($validated['content']),
                null,
                function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1,
            );
        } catch (\App\Support\BlogTooSimilarException $guard) {
            return back()->with('error', 'Blog generation rejected: '.$guard->getMessage());
        }

        $post = BlogPost::create([
            'author_id' => $request->user()->id,
            'title' => HtmlSanitizer::plain($validated['title']),
            'slug' => $slug,
            'category' => HtmlSanitizer::plain($validated['category']),
            'excerpt' => HtmlSanitizer::plain($validated['excerpt'] ?? Str::limit(strip_tags($validated['content']), 160)),
            'content' => HtmlSanitizer::clean($validated['content']),
            'featured_image' => HtmlSanitizer::plain($validated['featured_image'] ?? \App\Support\EditorialBlogMatrix::matchPhotoForTopic($validated['title'], $validated['category'])),
            'meta_title' => HtmlSanitizer::plain($validated['meta_title'] ?? '') ?: null,
            'meta_description' => HtmlSanitizer::plain($validated['meta_description'] ?? '') ?: null,
            'is_published' => $isPublished,
            'published_at' => $isPublished ? now() : null,
        ]);

        $tid = function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1;
        Cache::forget("tenant:{$tid}:home.blog_posts");
        Cache::forget("blog.categories.t{$tid}");
        Cache::forget('seo.sitemap.xml');

        if ($isPublished && ! $post->is_published && $post->duplicateMatch !== null) {
            return back()->with('warning', "Saved '{$post->title}' as DRAFT (duplicate blocked): ".\App\Support\BlogDuplicateDetector::formatReason($post->duplicateMatch));
        }
        Cache::forget('home.blog_posts');
        Cache::forget('seo.sitemap.xml');

        if ($post->is_published) {
            try {
                app(\App\Services\SocialAutopostService::class)->handleSingleBlogPublished($post, true);
            } catch (\Throwable) {
            }
        }

        return back()->with('success', 'Blog article published.');
    }

    public function destroyBlogPost(BlogPost $post): RedirectResponse
    {
        $post->delete();
        $tid = function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1;
        Cache::forget("tenant:{$tid}:home.blog_posts");
        Cache::forget('home.blog_posts');
        Cache::forget('seo.sitemap.xml');

        return back()->with('success', 'Blog article deleted.');
    }

    // --- Financials CSV Export ---
}
