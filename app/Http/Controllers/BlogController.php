<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\BlogPost;
use App\Models\SeoSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BlogController extends Controller
{
    public function index(Request $request): View
    {
        $query = BlogPost::with('author')->published()->remitovaVisible();

        if ($request->filled('category')) {
            $query->where('category', trim((string) $request->category));
        }

        if ($request->filled('tag')) {
            $tag = trim((string) $request->tag);
            $query->where('tags', 'like', '%'.addcslashes($tag, '%_').'%');
        }

        if ($request->filled('q')) {
            $term = trim((string) $request->q);
            $like = '%'.addcslashes($term, '%_').'%';
            $query->where(function ($q) use ($like) {
                $q->where('title', 'like', $like)
                    ->orWhere('excerpt', 'like', $like)
                    ->orWhere('meta_keywords', 'like', $like)
                    ->orWhere('category', 'like', $like);
            });
        }

        $isUnfilteredFirstPage = ! $request->filled('category') && ! $request->filled('tag') && ! $request->filled('q') && (int) $request->integer('page', 1) <= 1;
        $featuredPost = $isUnfilteredFirstPage
            ? (BlogPost::with('author')->published()->remitovaVisible()->where('is_featured', true)->latest('published_at')->first()
                ?? BlogPost::with('author')->published()->remitovaVisible()->latest('published_at')->first())
            : null;

        if ($featuredPost) {
            $query->where('id', '!=', $featuredPost->id);
        }

        // simplePaginate/paginate keeps fast indexed scans even at large table scale
        $posts = $query->latest('published_at')->latest('id')->paginate(12)->withQueryString();
        $categoryCounts = $this->cachedCategoryCounts();
        $categories = $categoryCounts->keys()->values();
        $totalPublished = (int) $categoryCounts->sum();
        $seo = SeoSetting::whereIn('key', ['blog.index', 'blog'])->orderByRaw("CASE WHEN `key` = 'blog.index' THEN 0 ELSE 1 END")->first();

        return view('blog.index', compact('posts', 'featuredPost', 'categories', 'categoryCounts', 'totalPublished', 'seo'));
    }

    public function category(string $slug): View
    {
        $posts = BlogPost::with('author')
            ->published()->remitovaVisible()
            ->where(static function ($q) use ($slug): void {
                $q->where('category_slug', $slug)
                    ->orWhereRaw('LOWER(REPLACE(category, " ", "-")) = ?', [strtolower($slug)]);
            })
            ->latest('published_at')
            ->latest('id')
            ->paginate(12);

        $categoryCounts = $this->cachedCategoryCounts();
        $categories = $categoryCounts->keys()->values();
        $activeCategory = $posts->first()?->category ?? ucwords(str_replace('-', ' ', $slug));

        return view('blog.category', compact('posts', 'categories', 'categoryCounts', 'activeCategory', 'slug'));
    }

    public function show(string $slug): View
    {
        $post = BlogPost::with('author')->published()->remitovaVisible()->where('slug', $slug)->firstOrFail();
        $post->increment('views_count');

        $related = BlogPost::published()->remitovaVisible()
            ->where('id', '!=', $post->id)
            ->where('category', $post->category)
            ->latest('published_at')
            ->take(3)
            ->get();

        if ($related->count() < 3) {
            $excludeIds = $related->pluck('id')->push($post->id)->all();
            $fill = BlogPost::published()->remitovaVisible()
                ->whereNotIn('id', $excludeIds)
                ->latest('published_at')
                ->take(3 - $related->count())
                ->get();
            $related = $related->concat($fill);
        }

        $latest = BlogPost::published()->remitovaVisible()
            ->where('id', '!=', $post->id)
            ->latest('published_at')
            ->take(5)
            ->get(['id', 'title', 'slug', 'category', 'featured_image', 'published_at', 'reading_time_minutes']);

        $categoryCounts = $this->cachedCategoryCounts();
        $splitBody = $post->splitContentForInlineOg();

        return view('blog.show', compact('post', 'related', 'latest', 'categoryCounts', 'splitBody'));
    }

    public function apiIndex(Request $request): JsonResponse
    {
        $limit = max(1, min(50, (int) $request->integer('limit', 20)));
        $posts = BlogPost::with('author:id,name')
            ->published()->remitovaVisible()
            ->latest('published_at')
            ->take($limit)
            ->get();

        return response()->json(['status' => 'success', 'data' => $posts]);
    }

    /**
     * @return \Illuminate\Support\Collection<string, int>
     */
    private function cachedCategoryCounts()
    {
        $tid = function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1;
        $loader = static fn () => BlogPost::query()
            ->published()->remitovaVisible()
            ->select('category', DB::raw('COUNT(*) as total'))
            ->groupBy('category')
            ->orderByDesc('total')
            ->pluck('total', 'category');

        if (app()->runningUnitTests()) {
            return $loader();
        }

        return Cache::remember("blog.categories.t{$tid}", 300, $loader);
    }
}
