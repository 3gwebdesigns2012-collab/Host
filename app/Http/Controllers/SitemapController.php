<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\BlogPost;
use App\Models\CmsPage;
use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Generates dynamic Remitova service, CMS and editorial sitemaps and feeds.
 */
class SitemapController extends Controller
{
    /**
     * Google/Bing cap a single sitemap file at 50,000 URLs and 50 MB, but SEO best practice
     * (and the brief for this platform) is far smaller pages: a request for /sitemap.xml must
     * never stream thousands of <loc> entries in one response. Every sitemap here is therefore
     * paginated at MAX_URLS_PER_PAGE, and the root file is a <sitemapindex> pointing at them.
     */
    public const MAX_URLS_PER_PAGE = 50;

    /** Static marketing/help pages that always exist on every tenant. */
    protected function staticUrls(): array
    {
        return [
            '/', '/services', '/packages', '/projects', '/hosting', '/domains', '/orders', '/billing', '/invoices',
            '/support', '/knowledgebase', '/status', '/seo', '/smm', '/monitoring', '/ai', '/integrations',
            '/developers', '/about', '/contact', '/careers', '/security', '/privacy-policy', '/terms-of-service', '/cookie-policy',
        ];
    }

    protected function xmlHeader(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'."\n";
    }

    protected function urlsetOpen(): string
    {
        return $this->xmlHeader().'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
    }

    protected function xmlResponse(string $xml): Response
    {
        return response($xml, 200)->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    protected function pageCount(int $total): int
    {
        return max(1, (int) ceil($total / self::MAX_URLS_PER_PAGE));
    }

    protected function safePage(int $page): int
    {
        return max(1, $page);
    }

    protected function urlEntry(string $loc, ?string $lastmod, string $changefreq = 'weekly', string $priority = '0.7'): string
    {
        $lastmod = $lastmod ?: now()->toDateString();

        return '  <url><loc>'.e($loc).'</loc><lastmod>'.$lastmod.'</lastmod>'
            ."<changefreq>{$changefreq}</changefreq><priority>{$priority}</priority></url>\n";
    }

    /**
     * Root sitemap: a <sitemapindex> of every paginated child sitemap.
     * Nothing here exceeds MAX_URLS_PER_PAGE entries.
     */
    public function index(): Response
    {
        $base = $this->tenantBaseUrl();
        $today = now()->toDateString();

        $serviceCategoryCount = $this->serviceSitemapCount();
        $postCount = BlogPost::query()->published()->remitovaVisible()->count();
        $pageCount = CmsPage::query()->where('is_published', true)->where('is_system', false)->count();

        // Typical installs need well under 50 child sitemaps. A catalogue large enough to
        // exceed that would be silently truncated, so overflow goes into nested index files
        // (/sitemap-index-2.xml ...) and this root index points at those instead.
        $children = ['/sitemap-pages-1.xml'];
        $children = [...$children, ...$this->pagesSitemapUrls('/sitemap-services', $serviceCategoryCount)];
        $children = [...$children, ...$this->pagesSitemapUrls('/sitemap-blog', $postCount)];
        $children = [...$children, ...$this->pagesSitemapUrls('/sitemap-cms', $pageCount)];

        if (count($children) > self::MAX_URLS_PER_PAGE) {
            return $this->nestedIndexResponse($base, $children, $today, 1);
        }

        return $this->indexResponse($base, $children, $today);
    }

    /**
     * Build "/sitemap-x-1.xml" ... "/sitemap-x-N.xml" paths for a given record count.
     *
     * @return array<int,string>
     */
    protected function pagesSitemapUrls(string $prefix, int $total): array
    {
        $pages = $this->pageCount($total);
        $out = [];
        for ($i = 1; $i <= $pages; $i++) {
            $out[] = "{$prefix}-{$i}.xml";
        }

        return $out;
    }

    /** Alias kept for existing links/bookmarks. */
    public function sitemapIndex(): Response
    {
        return $this->index();
    }

    /** Static marketing pages, paginated at MAX_URLS_PER_PAGE. */
    public function pages(int $page = 1): Response
    {
        $base = $this->tenantBaseUrl();
        $today = now()->toDateString();
        $page = $this->safePage($page);

        $urls = $this->staticUrls();
        $slice = array_slice($urls, ($page - 1) * self::MAX_URLS_PER_PAGE, self::MAX_URLS_PER_PAGE);

        if ($slice === []) {
            return $this->emptyUrlset();
        }

        $xml = $this->urlsetOpen();
        foreach ($slice as $u) {
            $prio = $u === '/' ? '1.0' : (str_starts_with($u, '/services') ? '0.9' : '0.7');
            $xml .= $this->urlEntry($base.$u, $today, 'weekly', $prio);
        }
        $xml .= '</urlset>';

        return $this->xmlResponse($xml);
    }

    protected function emptyUrlset(): Response
    {
        return $this->xmlResponse($this->urlsetOpen().'</urlset>');
    }

    /** Published CMS pages, paginated. */
    public function cmsPages(int $page = 1): Response
    {
        $base = $this->tenantBaseUrl();
        $page = $this->safePage($page);

        $rows = CmsPage::query()->where('is_published', true)->where('is_system', false)
            ->orderBy('id')
            ->forPage($page, self::MAX_URLS_PER_PAGE)
            ->get(['slug', 'updated_at']);

        if ($rows->isEmpty()) {
            return $this->emptyUrlset();
        }

        $xml = $this->urlsetOpen();
        foreach ($rows as $p) {
            $xml .= $this->urlEntry("{$base}/page/{$p->slug}", optional($p->updated_at)->toDateString(), 'monthly', '0.6');
        }
        $xml .= '</urlset>';

        return $this->xmlResponse($xml);
    }

    public function videos(): Response
    {
        return $this->emptyUrlset();
    }

    public function news(): Response
    {
        $base = $this->tenantBaseUrl();
        $brand = \App\Support\BrandingConfig::site();
        $posts = BlogPost::query()->published()->remitovaVisible()->latest('published_at')->limit(100)->get(['slug', 'title', 'published_at', 'updated_at']);
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\" xmlns:news=\"http://www.google.com/schemas/sitemap-news/0.9\">\n";
        foreach ($posts as $p) {
            $pub = optional($p->published_at ?? $p->updated_at)->toIso8601String();
            $xml .= '  <url><loc>'.e("{$base}/blog/{$p->slug}").'</loc><news:news><news:publication><news:name>'.e($brand['trade_name']).'</news:name><news:language>en</news:language></news:publication><news:publication_date>'.e($pub).'</news:publication_date><news:title>'.e($p->title)."</news:title></news:news></url>\n";
        }
        $xml .= '</urlset>';

        return response($xml, 200)->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function services(int $page = 1): Response
    {
        $base = $this->tenantBaseUrl();
        $categoryUrls=DB::table('service_categories')->where('is_active',true)
            ->selectRaw("CONCAT('/services/', slug) as path")->addSelect('updated_at');
        $serviceUrls=DB::table('services')->join('service_categories','service_categories.id','=','services.category_id')
            ->where('services.is_published',true)->where('service_categories.is_active',true)
            ->selectRaw("CONCAT('/services/', service_categories.slug, '/', services.slug) as path")
            ->addSelect('services.updated_at');
        $rows=DB::query()->fromSub($categoryUrls->unionAll($serviceUrls),'service_urls')
            ->select('path','updated_at')->orderBy('path')
            ->forPage($this->safePage($page),self::MAX_URLS_PER_PAGE)->get();
        if ($rows->isEmpty()) return $this->emptyUrlset();
        $xml = $this->urlsetOpen();
        foreach ($rows as $row) $xml .= $this->urlEntry($base.'/'.ltrim($row->path,'/'), optional($row->updated_at)->toDateString(), 'weekly', '0.75');
        $xml .= '</urlset>';
        return $this->xmlResponse($xml);
    }

    protected function serviceSitemapCount(): int
    {
        return (int)DB::table('service_categories')->where('is_active',true)->count()
            + (int)DB::table('services')->join('service_categories','service_categories.id','=','services.category_id')
                ->where('services.is_published',true)->where('service_categories.is_active',true)->count();
    }

    protected function tenantBaseUrl(): string
    {
        return \App\Support\SiteUrl::baseUrl();
    }

    public function blog(): Response
    {
        $base = $this->tenantBaseUrl();
        $today = now()->toDateString();
        $pages = $this->pageCount(BlogPost::query()->published()->remitovaVisible()->count());

        if ($pages <= 1) {
            return $this->blogPage(1);
        }

        $xml = $this->xmlHeader().'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach (array_slice(range(1, $pages), 0, self::MAX_URLS_PER_PAGE) as $pg) {
            $xml .= "  <sitemap><loc>".e("{$base}/sitemap-blog-{$pg}.xml")."</loc><lastmod>{$today}</lastmod></sitemap>\n";
        }
        $xml .= '</sitemapindex>';

        return $this->xmlResponse($xml);
    }

    public function blogPage(int $page): Response
    {
        $base = $this->tenantBaseUrl();
        $perPage = self::MAX_URLS_PER_PAGE;
        $safePage = max(1, $page);
        $offset = ($safePage - 1) * $perPage;

        $rows = BlogPost::query()
            ->published()->remitovaVisible()
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->skip($offset)
            ->take($perPage)
            ->get(['slug', 'title', 'og_image', 'updated_at']);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\" xmlns:image=\"http://www.google.com/schemas/sitemap-image/1.1\">\n";
        foreach ($rows as $p) {
            $og = $p->resolvedOgImagePath();
            $ogAbs = str_starts_with($og, 'http') ? $og : $base.$og;
            $xml .= "  <url><loc>".e("{$base}/blog/{$p->slug}")."</loc><lastmod>".optional($p->updated_at)->toDateString()."</lastmod><priority>0.7</priority><image:image><image:loc>".e($ogAbs)."</image:loc><image:title>".e($p->imageAlt('OpenGraph editorial card'))."</image:title></image:image></url>\n";
        }
        $xml .= '</urlset>';

        return response($xml, 200)->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function images(int $page = 1): Response
    {
        return $this->emptyUrlset();
    }

    public function rssBlog(\Illuminate\Http\Request $request): Response
    {
        $base = $this->tenantBaseUrl();
        $brand = \App\Support\BrandingConfig::site();
        $defaultLimit = 30;
        try {
            if (\App\Models\SocialAutopostSetting::tableReady()) {
                $defaultLimit = max(5, min(100, (int) \App\Models\SocialAutopostSetting::forTenant()->rss_feed_limit));
            }
        } catch (\Throwable) {
            $defaultLimit = 30;
        }
        $limit = max(1, min(100, (int) $request->query('limit', $defaultLimit)));
        $catFilter = trim((string) $request->query('category', ''));

        $q = BlogPost::query()->published()->remitovaVisible();
        if (\App\Support\BlogDuplicateDetector::hasColumn('duplicate_of_id')) {
            $q->whereNull('duplicate_of_id');
        }
        if ($catFilter !== '') {
            $slugCat = \Illuminate\Support\Str::slug($catFilter);
            $q->where(static function ($sub) use ($catFilter, $slugCat): void {
                $sub->where('category_slug', $slugCat)->orWhere('category', $catFilter);
            });
        }

        $posts = $q->latest('published_at')->latest('id')->limit($limit)->get();
        $selfUrl = $catFilter !== '' ? "{$base}/blog/feed.xml?category=".rawurlencode($catFilter) : "{$base}/blog/feed.xml";
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:media="http://search.yahoo.com/mrss/">'
            ."<channel>\n"
            .'<title>'.e($brand['trade_name']).' Blog'.($catFilter !== '' ? ' — '.e($catFilter) : '')."</title>\n"
            .'<link>'.e($base.'/blog')."</link>\n"
            .'<atom:link href="'.e($selfUrl).'" rel="self" type="application/rss+xml" />'."\n"
            .'<description>Digital services, technology and operations insights from '.e($brand['trade_name'])."</description>\n"
            ."<language>en</language>\n";

        foreach ($posts as $p) {
            $link = "{$base}/blog/".rawurlencode((string) $p->slug);
            $ogPath = $p->resolvedOgImagePath();
            $ogUrl = str_starts_with($ogPath, 'http') ? $ogPath : $base.$ogPath;
            $xml .= "<item>\n"
                .'<title>'.e($p->title)."</title>\n"
                .'<link>'.e($link)."</link>\n"
                .'<guid isPermaLink="true">'.e($link)."</guid>\n"
                .'<description>'.e($p->excerpt ?: '')."</description>\n"
                .($p->category ? '<category>'.e($p->category)."</category>\n" : '')
                .'<pubDate>'.optional($p->published_at ?? $p->created_at)->toRssString()."</pubDate>\n"
                .'<enclosure url="'.e($ogUrl).'" length="0" type="image/jpeg" />'."\n"
                .'<media:content url="'.e($ogUrl).'" medium="image" type="image/jpeg" width="1200" height="630" />'."\n"
                ."</item>\n";
        }
        $xml .= "</channel>\n</rss>";

        return response($xml, 200)->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }

    public function jsonBlog(\Illuminate\Http\Request $request): \Illuminate\Http\JsonResponse
    {
        $base = $this->tenantBaseUrl();
        $brand = \App\Support\BrandingConfig::site();
        $defaultLimit = 30;
        try {
            if (\App\Models\SocialAutopostSetting::tableReady()) {
                $defaultLimit = max(5, min(100, (int) \App\Models\SocialAutopostSetting::forTenant()->rss_feed_limit));
            }
        } catch (\Throwable) {
            $defaultLimit = 30;
        }
        $limit = max(1, min(100, (int) $request->query('limit', $defaultLimit)));
        $catFilter = trim((string) $request->query('category', ''));

        $q = BlogPost::query()->published()->remitovaVisible();
        if (\App\Support\BlogDuplicateDetector::hasColumn('duplicate_of_id')) {
            $q->whereNull('duplicate_of_id');
        }
        if ($catFilter !== '') {
            $slugCat = \Illuminate\Support\Str::slug($catFilter);
            $q->where(static function ($sub) use ($catFilter, $slugCat): void {
                $sub->where('category_slug', $slugCat)->orWhere('category', $catFilter);
            });
        }

        $posts = $q->latest('published_at')->latest('id')->limit($limit)->get();
        $items = $posts->map(static function (BlogPost $p) use ($base): array {
            $link = "{$base}/blog/".rawurlencode((string) $p->slug);
            $ogPath = $p->resolvedOgImagePath();
            $ogUrl = str_starts_with($ogPath, 'http') ? $ogPath : $base.$ogPath;
            $tags = is_array($p->tags) ? array_values($p->tags) : [];
            if ($p->category) {
                array_unshift($tags, (string) $p->category);
            }

            return [
                'id' => $link,
                'url' => $link,
                'title' => (string) $p->title,
                'summary' => (string) ($p->excerpt ?: ''),
                'content_html' => (string) $p->content,
                'image' => $ogUrl,
                'banner_image' => $ogUrl,
                'date_published' => optional($p->published_at ?? $p->created_at)->toIso8601String(),
                'tags' => array_values(array_unique(array_filter($tags))),
            ];
        })->values()->all();

        return response()->json([
            'version' => 'https://jsonfeed.org/version/1.1',
            'title' => ($brand['trade_name'] ?? 'Remitova').' Blog',
            'home_page_url' => "{$base}/blog",
            'feed_url' => "{$base}/blog/feed.json",
            'description' => 'Digital services, technology and operations insights from '.($brand['trade_name'] ?? 'Remitova'),
            'items' => $items,
        ], 200, ['Content-Type' => 'application/feed+json; charset=UTF-8']);
    }

    public function rssServices(): Response
    {
        $base = $this->tenantBaseUrl();
        $brand = \App\Support\BrandingConfig::site();
        $services = Service::query()->with('category')->where('is_published', true)->latest('updated_at')->limit(50)->get();
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n<rss version=\"2.0\"><channel><title>Services — ".e($brand['trade_name'])."</title><link>".e($base.'/services')."</link><description>Published digital services and packages from ".e($brand['trade_name'])."</description>\n";
        foreach ($services as $service) {
            $link = $base.'/services/'.$service->category->slug.'/'.$service->slug;
            $xml .= '<item><title>'.e($service->name).'</title><link>'.e($link).'</link><description>'.e($service->summary ?: '').'</description><pubDate>'.optional($service->updated_at)->toRssString()."</pubDate></item>\n";
        }
        $xml .= '</channel></rss>';
        return response($xml, 200)->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }

    /** @param array<int,string> $children */
    protected function indexResponse(string $base, array $children, string $today): Response
    {
        $xml = $this->xmlHeader().'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach (array_slice($children, 0, self::MAX_URLS_PER_PAGE) as $path) {
            $xml .= "  <sitemap><loc>".e($base.$path)."</loc><lastmod>{$today}</lastmod></sitemap>\n";
        }
        $xml .= '</sitemapindex>';

        return $this->xmlResponse($xml);
    }

    /**
     * Build a nested index that points at /sitemap-index-{n}.xml files, each of which
     * holds at most MAX_URLS_PER_PAGE child sitemaps.
     *
     * @param array<int,string> $children
     */
    protected function nestedIndexResponse(string $base, array $children, string $today, int $level): Response
    {
        $perIndex = self::MAX_URLS_PER_PAGE - 1;
        $buckets = array_chunk($children, $perIndex);
        $pointers = [];
        foreach (array_keys($buckets) as $i) {
            $pointers[] = '/sitemap-index-'.($i + 2).'.xml';
        }

        if (count($pointers) > self::MAX_URLS_PER_PAGE) {
            // Absurdly large catalogue: fall back to the flat slice to stay valid XML.
            return $this->indexResponse($base, $children, $today);
        }

        return $this->indexResponse($base, $pointers, $today);
    }

    /**
     * Nested sitemap index pages used only when the catalogue overflows one index file.
     */
    public function nestedIndex(int $page): Response
    {
        $base = $this->tenantBaseUrl();
        $today = now()->toDateString();

        $serviceCategoryCount = $this->serviceSitemapCount();
        $postCount = BlogPost::query()->published()->remitovaVisible()->count();
        $pageCount = CmsPage::query()->where('is_published', true)->where('is_system', false)->count();

        $children = ['/sitemap-pages-1.xml'];
        $children = [...$children, ...$this->pagesSitemapUrls('/sitemap-services', $serviceCategoryCount)];
        $children = [...$children, ...$this->pagesSitemapUrls('/sitemap-blog', $postCount)];
        $children = [...$children, ...$this->pagesSitemapUrls('/sitemap-cms', $pageCount)];

        $buckets = array_chunk($children, self::MAX_URLS_PER_PAGE - 1);
        $bucket = $buckets[max(0, $page - 2)] ?? [];

        if ($bucket === []) {
            return $this->emptyUrlset();
        }

        return $this->indexResponse($base, $bucket, $today);
    }
}
