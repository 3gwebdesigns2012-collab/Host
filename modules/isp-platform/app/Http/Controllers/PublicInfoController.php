<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Http\Controllers\Api\PortalExtensionsController;
use App\Services\Extension\PublicTrust;
use App\Support\HtmlSanitizer;
use App\Support\PublicPageCatalog;
use App\Support\SiteContent;
use App\Support\SiteMenu;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Public information pages (master feature set, features 220–240): platform status page, knowledge base and changelog.
 * The data is the same the JSON endpoints (/api/public/*) serve to the captive portals and the customer portal.
 */
final class PublicInfoController extends Controller
{
    private const SITEMAP_URL_LIMIT = 50_000;
    /** Public editorial page created and maintained from the admin dashboard. */
    public function sitePage(string $slug): View
    {
        request()->attributes->set('cms_public_page', true);
        abort_unless(PublicPageCatalog::validSlug($slug), 404);
        $page = DB::table('site_pages')->where('slug', $slug)->where('published', true)->where('is_blog_post', false)->first();
        abort_unless($page, 404);
        $content = HtmlSanitizer::clean((string)$page->content);
        $summary = trim(strip_tags((string)($page->seo_description ?: $page->summary)));
        if ($summary === '') { $summary = trim(strip_tags((string)$content)); }
        $seoTitle = trim((string)$page->seo_title) ?: SiteContent::title((string)$page->title);
        $generatedImage = URL::to('/og/cms/'.(string)$page->slug.'.svg');
        $image = $generatedImage;
        $pageImage = $this->publicImage((string)$page->image_url) ?: $generatedImage;
        $canonical = $this->publicUrl((string)$page->canonical_url) ?: request()->url();
        return view('pages.site-page', [
            'page' => $page,
            'safeContent' => $content,
            'seoTitle' => $seoTitle,
            'seoDescription' => Str::limit($summary, 160, ''),
            'imageUrl' => $pageImage,
            'brandCover' => $pageImage !== $generatedImage && ! $this->isGeneratedOgImage((string)$page->image_url),
            'seoImageUrl' => $image,
            'canonicalUrl' => $canonical,
            'site' => SiteContent::all(),
        ]);
    }

    /** Searchable public blog index with bounded database pagination across the complete CMS catalogue. */
    public function blog(Request $request): View
    {
        request()->attributes->set('cms_public_page', true);
        // Preserve-mode installs can briefly serve the new route before the first public-CMS
        // migration has created its table. Inspect the live schema once, then build a query only
        // from columns that exist on this deployment instead of turning /blog into a 500.
        $available = Schema::hasTable('site_pages')
            ? array_fill_keys(Schema::getColumnListing('site_pages'), true)
            : [];
        $required = ['slug', 'title', 'published', 'is_blog_post'];
        $blogCatalogAvailable = array_diff($required, array_keys($available)) === [];
        $hasCategory = isset($available['category']);
        $hasKeywords = isset($available['seo_keywords']);
        $searchValue = $request->query('q', '');
        $categoryValue = $request->query('category', '');
        $search = is_scalar($searchValue) ? trim((string)$searchValue) : '';
        $category = is_scalar($categoryValue) ? trim((string)$categoryValue) : '';
        $pageValue = $request->query('page', 1);
        $currentPage = is_scalar($pageValue) ? filter_var($pageValue, FILTER_VALIDATE_INT) : false;
        $currentPage = is_int($currentPage) && $currentPage > 0 ? $currentPage : 1;
        $posts = new LengthAwarePaginator([], 0, PublicPageCatalog::BLOG_PAGE_SIZE, $currentPage, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);
        $categories = [];
        if ($blogCatalogAvailable) {
            $select = array_values(array_intersect(
                ['id', 'slug', 'title', 'summary', 'seo_description', 'image_url', 'published_at', 'category'],
                array_keys($available),
            ));
            $query = DB::table('site_pages')->select($select)
                ->where('published', true)->where('is_blog_post', true);
            if ($search !== '') {
                $query->where(static function ($where) use ($search, $hasKeywords, $available) {
                    $term = '%'.$search.'%';
                    $where->where('title', 'like', $term);
                    if (isset($available['summary'])) { $where->orWhere('summary', 'like', $term); }
                    if ($hasKeywords) { $where->orWhere('seo_keywords', 'like', $term); }
                });
            }
            if ($category !== '' && $hasCategory) { $query->where('category', $category); }
            if (isset($available['published_at'])) { $query->orderByDesc('published_at'); }
            if (isset($available['id'])) { $query->orderByDesc('id'); }
            else { $query->orderBy('slug'); }
            $posts = $query->paginate(PublicPageCatalog::BLOG_PAGE_SIZE)->appends($request->query());
            $posts->getCollection()->transform(function ($post) {
                $post->summary = (string)($post->summary ?? '');
                $post->seo_description = (string)($post->seo_description ?? '');
                $post->published_at = $post->published_at ?? null;
                $post->category = (string)($post->category ?? '');
                $rawImage = (string)($post->image_url ?? '');
                $resolved = $this->publicImage($rawImage);
                $post->image_url = $resolved ?: URL::to('/og/cms/'.(string)$post->slug.'.svg');
                $post->brand_cover = $resolved !== null && ! $this->isGeneratedOgImage($rawImage);
                return $post;
            });
            $categories = $hasCategory
                ? DB::table('site_pages')->where('published', true)->where('is_blog_post', true)->whereNotNull('category')->where('category', '<>', '')->distinct()->orderBy('category')->pluck('category')->all()
                : [];
        }
        $seo = SiteContent::all()['seo'];
        return view('pages.blog', [
            'posts' => $posts,
            'categories' => $categories,
            'blogCatalogAvailable' => $blogCatalogAvailable,
            'queryText' => $search,
            'selectedCategory' => $category,
            'seoTitle' => trim((string)($seo['blog_title'] ?? '')) ?: SiteContent::title('Blog'),
            'seoDescription' => trim((string)($seo['blog_description'] ?? '')) ?: 'Practical internet, router and Wi-Fi guides for Kenyan homes, businesses and network operators.',
            'seoKeywords' => 'Kenya internet guides, router troubleshooting, MikroTik, Wi-Fi, ISP operations, network routing, RemitOva.co.ke',
            'site' => SiteContent::all(),
        ]);
    }

    /** A published blog post, with a canonical URL and independent search/social metadata. */
    public function blogArticle(string $slug): View
    {
        request()->attributes->set('cms_public_page', true);
        abort_unless(PublicPageCatalog::validSlug($slug), 404);
        $post = DB::table('site_pages')->where('slug', $slug)->where('published', true)->where('is_blog_post', true)->first();
        abort_unless($post, 404);
        $content = HtmlSanitizer::clean((string)$post->content);
        // Render legacy generated posts without the obsolete "draft" disclaimer, without writing to their records.
        $legacyGeneratedNotice = 'This RemitOva.co.ke draft is prepared for technical review.';
        if ((int) ($post->generation_sequence ?? 0) > 0 && str_contains($content, $legacyGeneratedNotice)) {
            $content = str_replace($legacyGeneratedNotice, 'RemitOva.co.ke shares practical network guidance.', $content);
            $content = str_replace('before publishing.', 'before applying changes.', $content);
        }
        $description = trim(strip_tags((string)($post->seo_description ?: $post->summary)));
        if ($description === '') { $description = trim(strip_tags((string)$content)); }
        $generatedImage = URL::to('/og/cms/'.(string)$post->slug.'.svg');
        $content = $this->insertCenteredArticleOgImage($content, $generatedImage, (string)$post->title);
        $rawImage = (string)$post->image_url;
        $resolvedImage = $this->publicImage($rawImage);
        return view('pages.blog-article', [
            'post' => $post,
            'safeContent' => $content,
            'seoTitle' => trim((string)$post->seo_title) ?: SiteContent::title((string)$post->title),
            'seoDescription' => Str::limit($description, 160, ''),
            'imageUrl' => $resolvedImage ?: $generatedImage,
            'brandCover' => $resolvedImage !== null && ! $this->isGeneratedOgImage($rawImage),
            'seoImageUrl' => $generatedImage,
            'canonicalUrl' => $this->publicUrl((string)$post->canonical_url) ?: request()->url(),
            'site' => SiteContent::all(),
        ]);
    }

    /** Sitemap index; child files are split into the protocol-safe 50,000-URL limit. */
    public function sitemap()
    {
        $paths = ['/sitemap/core.xml'];
        try {
            $pageCount = Schema::hasTable('site_pages')
                ? (int) DB::table('site_pages')->where('published', true)->count()
                : 0;
        } catch (\Throwable) { $pageCount = 0; }
        for ($page = 1, $last = (int) ceil($pageCount / self::SITEMAP_URL_LIMIT); $page <= $last; $page++) {
            $paths[] = '/sitemap/pages/'.$page.'.xml';
        }
        try {
            $kbCount = Schema::hasTable('kb_articles')
                ? (int) DB::table('kb_articles')->where('published', true)->whereIn('audience', ['public', 'customers'])->count()
                : 0;
        } catch (\Throwable) { $kbCount = 0; }
        for ($page = 1, $last = (int) ceil($kbCount / self::SITEMAP_URL_LIMIT); $page <= $last; $page++) {
            $paths[] = '/sitemap/kb/'.$page.'.xml';
        }
        try {
            $productCount = Schema::hasTable('shop_products')
                ? (int) DB::table('shop_products')->whereNull('deleted_at')->where('is_published', true)->where('is_on_sale', true)->count()
                : 0;
        } catch (\Throwable) { $productCount = 0; }
        for ($page = 1, $last = (int) ceil($productCount / self::SITEMAP_URL_LIMIT); $page <= $last; $page++) {
            $paths[] = '/sitemap/products/'.$page.'.xml';
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($paths as $path) {
            $xml .= '<sitemap><loc>'.htmlspecialchars(URL::to($path), ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc></sitemap>';
        }
        $xml .= '</sitemapindex>';
        return $this->sitemapXmlResponse($xml);
    }

    /** The fixed, service and package URLs stay in a small dedicated sitemap. */
    public function sitemapCore()
    {
        return $this->sitemapXmlResponse($this->sitemapUrlset($this->coreSitemapEntries()));
    }

    /** A bounded shard of published CMS pages and posts. */
    public function sitemapPages(int $page)
    {
        abort_unless($page > 0 && Schema::hasTable('site_pages'), 404);
        $total = (int) DB::table('site_pages')->where('published', true)->count();
        abort_if($page > (int) ceil($total / self::SITEMAP_URL_LIMIT), 404);
        $rows = DB::table('site_pages')->where('published', true)->orderBy('id')
            ->offset(($page - 1) * self::SITEMAP_URL_LIMIT)->limit(self::SITEMAP_URL_LIMIT)
            ->get(['slug', 'is_blog_post', 'updated_at']);
        $entries = [];
        foreach ($rows as $row) {
            $slug = (string) $row->slug;
            $blogPost = (bool) $row->is_blog_post;
            if (! $blogPost && ! PublicPageCatalog::validSlug($slug)) { continue; }
            $entries[] = [
                'path' => ($blogPost ? '/blog/' : '/').$slug,
                'lastmod' => $this->sitemapDate($row->updated_at),
            ];
        }
        return $this->sitemapXmlResponse($this->sitemapUrlset($entries));
    }

    /** A bounded shard for public/customer knowledge-base articles. */
    public function sitemapKnowledgeBase(int $page)
    {
        abort_unless($page > 0 && Schema::hasTable('kb_articles'), 404);
        $query = DB::table('kb_articles')->where('published', true)->whereIn('audience', ['public', 'customers']);
        $total = (int) (clone $query)->count();
        abort_if($page > (int) ceil($total / self::SITEMAP_URL_LIMIT), 404);
        $rows = $query->orderBy('id')->offset(($page - 1) * self::SITEMAP_URL_LIMIT)
            ->limit(self::SITEMAP_URL_LIMIT)->get(['slug', 'updated_at']);
        $entries = [];
        foreach ($rows as $row) {
            $slug = (string) $row->slug;
            if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1) { continue; }
            $entries[] = ['path' => '/kb/'.$slug, 'lastmod' => $this->sitemapDate($row->updated_at)];
        }
        return $this->sitemapXmlResponse($this->sitemapUrlset($entries));
    }

    /** A protocol-safe, bounded shard of every published shop product URL. */
    public function sitemapProducts(int $page)
    {
        abort_unless($page > 0 && Schema::hasTable('shop_products'), 404);
        $query = DB::table('shop_products')->whereNull('deleted_at')->where('is_published', true)->where('is_on_sale', true);
        $total = (int) (clone $query)->count();
        abort_if($page > (int) ceil($total / self::SITEMAP_URL_LIMIT), 404);
        $rows = $query->orderBy('id')->offset(($page - 1) * self::SITEMAP_URL_LIMIT)
            ->limit(self::SITEMAP_URL_LIMIT)->get(['slug', 'updated_at']);
        $entries = [];
        foreach ($rows as $row) {
            $slug = (string) $row->slug;
            if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1) { continue; }
            $entries[] = ['path' => '/shop/products/'.$slug, 'lastmod' => $this->sitemapDate($row->updated_at)];
        }

        return $this->sitemapXmlResponse($this->sitemapUrlset($entries));
    }

    /** A bounded HTML directory for people; the XML sitemap index carries the complete catalogue. */
    public function sitemapPage(): View
    {
        request()->attributes->set('cms_public_page', true);
        $groups = [];
        foreach ($this->sitemapEntries() as $entry) { $groups[$entry['group']][] = $entry; }
        return view('pages.sitemap', [
            'sitemapGroups' => $groups,
            'seoTitle' => SiteContent::title('Sitemap'),
            'seoDescription' => 'Browse RemitOva public pages, internet billing services, packages, shop products and recent help articles. The XML sitemap index lists all published guides.',
            'site' => SiteContent::all(),
        ]);
    }

    /** Crawler rules keep authentication and console surfaces out of indexes and publish the live sitemap URL. */
    public function robots()
    {
        $body = "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /reseller/\nDisallow: /client/\nDisallow: /dashboard\nDisallow: /login\nDisallow: /register\nDisallow: /verify\nDisallow: /mfa\nDisallow: /recover-2fa\nDisallow: /security\nDisallow: /api/\nSitemap: ".URL::to('/sitemap.xml')."\n";
        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    /** RSS 2.0 feed for published blog posts; all text is escaped as XML, never inserted as markup. */
    public function feed()
    {
        $brand = SiteContent::all()['brand'];
        try {
            $posts = DB::table('site_pages')->where('published', true)->where('is_blog_post', true)
                ->orderByDesc('published_at')->orderByDesc('id')->limit(50)
                ->get(['slug', 'title', 'summary', 'seo_description', 'published_at', 'updated_at']);
        } catch (\Throwable) {
            $posts = collect();
        }
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $xml = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel>';
        $xml .= '<title>'.$escape((string)($brand['name'] ?? 'RemitOva').' news and guides').'</title>';
        $xml .= '<link>'.$escape(URL::to('/blog')).'</link><description>'.$escape((string)(SiteContent::all()['seo']['blog_description'] ?? 'Product news and practical guides.')).'</description>';
        $xml .= '<atom:link xmlns:atom="http://www.w3.org/2005/Atom" href="'.$escape(URL::to('/feed.xml')).'" rel="self" type="application/rss+xml"/>';
        foreach ($posts as $post) {
            $link = URL::to('/blog/'.(string)$post->slug);
            $description = trim(strip_tags((string)($post->seo_description ?: $post->summary ?: '')));
            $published = strtotime((string)($post->published_at ?: $post->updated_at));
            $xml .= '<item><title>'.$escape((string)$post->title).'</title><link>'.$escape($link).'</link><guid isPermaLink="true">'.$escape($link).'</guid>';
            if ($description !== '') { $xml .= '<description>'.$escape($description).'</description>'; }
            if ($published !== false) { $xml .= '<pubDate>'.$escape(gmdate(DATE_RSS, $published)).'</pubDate>'; }
            $xml .= '</item>';
        }
        $xml .= '</channel></rss>';
        return response($xml, 200, ['Content-Type' => 'application/rss+xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=1800']);
    }

    /** @return array<int,array{path:string,title:string,group:string,lastmod:?string}> */
    private function sitemapEntries(): array
    {
        $entries = $this->coreSitemapEntries();
        try {
            foreach (DB::table('site_pages')->where('published', true)->orderByDesc('updated_at')->orderByDesc('id')
                ->limit(100)->get(['slug', 'title', 'is_blog_post', 'updated_at']) as $page) {
                $blogPost = (bool) $page->is_blog_post;
                if (! $blogPost && ! PublicPageCatalog::validSlug((string) $page->slug)) { continue; }
                $entries[] = [
                    'path' => ($blogPost ? '/blog/' : '/').(string) $page->slug,
                    'title' => (string) $page->title,
                    'group' => $blogPost ? 'Recent blog guides' : 'Recent public pages',
                    'lastmod' => $this->sitemapDate($page->updated_at),
                ];
            }
        } catch (\Throwable) {}
        try {
            foreach (DB::table('kb_articles')->where('published', true)->whereIn('audience', ['public', 'customers'])
                ->orderByDesc('updated_at')->orderByDesc('id')->limit(100)->get(['slug', 'title', 'updated_at']) as $article) {
                if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', (string) $article->slug) !== 1) { continue; }
                $entries[] = [
                    'path' => '/kb/'.(string) $article->slug,
                    'title' => (string) $article->title,
                    'group' => 'Recent help articles',
                    'lastmod' => $this->sitemapDate($article->updated_at),
                ];
            }
        } catch (\Throwable) {}

        $unique = [];
        foreach ($entries as $entry) { $unique[$entry['path']] ??= $entry; }
        return array_values($unique);
    }

    /** @return array<int,array{path:string,title:string,group:string,lastmod:?string}> */
    private function coreSitemapEntries(): array
    {
        $entries = [];
        $add = static function (string $path, string $title, string $group, mixed $updatedAt = null) use (&$entries): void {
            if ($path === '' || $path[0] !== '/') { return; }
            $timestamp = $updatedAt ? strtotime((string) $updatedAt) : false;
            $entries[] = ['path' => $path, 'title' => $title, 'group' => $group, 'lastmod' => $timestamp !== false ? gmdate('Y-m-d', $timestamp) : null];
        };
        foreach ([
            ['/', 'Home', 'Main pages'], ['/services', 'Services', 'Main pages'], ['/packages', 'Billing packages', 'Main pages'],
            ['/pricing', 'Pricing', 'Main pages'], ['/features', 'Features', 'Main pages'], ['/billing', 'Billing', 'Main pages'],
            ['/about', 'About RemitOva', 'Main pages'], ['/contact', 'Contact', 'Main pages'], ['/support', 'Help center', 'Main pages'],
            ['/faq', 'Frequently asked questions', 'Main pages'], ['/shop', 'Routers, modems and Wi-Fi accessories', 'Shop'], ['/privacy', 'Privacy policy', 'Trust and privacy'],
            ['/terms', 'Terms of service', 'Trust and privacy'], ['/privacy-center', 'Privacy center', 'Trust and privacy'],
            ['/privacy/request', 'Privacy request', 'Trust and privacy'], ['/trust-center', 'Trust center', 'Trust and privacy'],
            ['/status', 'Platform status', 'Help and updates'], ['/kb', 'Knowledge base', 'Help and updates'],
            ['/changelog', 'Changelog', 'Help and updates'], ['/blog', 'Blog', 'Help and updates'],
        ] as [$path, $title, $group]) { $add($path, $title, $group); }
        foreach (SiteMenu::SERVICES as $service) {
            $add('/services/'.(string) $service['slug'], (string) $service['title'], 'Billing services');
        }
        try {
            $remaining = max(0, self::SITEMAP_URL_LIMIT - count($entries));
            foreach (DB::table('platform_plans')->where('enabled', true)->whereNotNull('slug')
                ->orderBy('id')->limit($remaining)->get(['slug', 'name', 'updated_at']) as $plan) {
                if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', (string) $plan->slug) === 1) {
                    $add('/packages/'.(string) $plan->slug, (string) $plan->name, 'Billing packages', $plan->updated_at);
                }
            }
        } catch (\Throwable) {}
        $unique = [];
        foreach ($entries as $entry) { $unique[$entry['path']] ??= $entry; }
        return array_values($unique);
    }

    /** @param iterable<array{path:string,lastmod?:?string}> $entries */
    private function sitemapUrlset(iterable $entries): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($entries as $entry) {
            $xml .= '<url><loc>'.htmlspecialchars(URL::to($entry['path']), ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc>';
            if (! empty($entry['lastmod'])) { $xml .= '<lastmod>'.htmlspecialchars((string) $entry['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8').'</lastmod>'; }
            $xml .= '</url>';
        }
        return $xml.'</urlset>';
    }

    private function sitemapDate(mixed $updatedAt): ?string
    {
        $timestamp = $updatedAt ? strtotime((string) $updatedAt) : false;
        return $timestamp !== false ? gmdate('Y-m-d', $timestamp) : null;
    }

    private function sitemapXmlResponse(string $xml)
    {
        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=1800']);
    }

    /** Insert the same slug-specific Open Graph card halfway through the already-sanitized article body. */
    private function insertCenteredArticleOgImage(string $content, string $imageUrl, string $title): string
    {
        $alt = 'RemitOva.co.ke Open Graph image for '.$title;
        $figure = '<figure class="article-og-card"><img src="'.htmlspecialchars($imageUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" alt="'.htmlspecialchars($alt, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" loading="lazy" decoding="async"><figcaption>'.htmlspecialchars('RemitOva.co.ke · '.$title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</figcaption></figure>';
        $matches = [];
        $count = preg_match_all('#</(?:p|h2|h3|h4|ul|ol|blockquote|pre)>#i', $content, $matches, PREG_OFFSET_CAPTURE);
        if ($count === false) { return $content.$figure; }
        if ($count === 0) {
            $wordMatches = [];
            $wordCount = preg_match_all('/\S+/u', $content, $wordMatches, PREG_OFFSET_CAPTURE);
            if ($wordCount === false || $wordCount === 0) { return $content.$figure; }
            $midpointWord = $wordMatches[0][intdiv($wordCount - 1, 2)];
            $position = $midpointWord[1] + strlen($midpointWord[0]);
            return substr($content, 0, $position).$figure.substr($content, $position);
        }
        $midpoint = $matches[0][intdiv($count - 1, 2)];
        $position = $midpoint[1] + strlen($midpoint[0]);
        return substr($content, 0, $position).$figure.substr($content, $position);
    }

    private function publicImage(string $url): ?string
    {
        return $this->publicUrl($url);
    }

    private function isGeneratedOgImage(string $url): bool
    {
        $path = (string)(parse_url(trim($url), PHP_URL_PATH) ?: $url);
        return preg_match('#^/og/cms/[a-z0-9]+(?:-[a-z0-9]+)*\\.svg$#', $path) === 1;
    }

    private function publicUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') { return null; }
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) { return URL::to($url); }
        if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) { return null; }
        return $url;
    }

    public function status(): View
    {
        $data = app(PortalExtensionsController::class)->statusData(false);
        if (! $data['enabled']) { abort(404); }
        return $this->page('status', [
            'eyebrow' => 'PLATFORM STATUS', 'title' => $data['title'], 'lead' => $data['note'] !== '' ? $data['note'] : 'Live state of the RemitOva billing platform: payments, portals, routers and APIs.', 'crumb' => 'Status',
            'actions' => [['Subscribe to updates', '/contact', 'ghost'], ['Report a problem', '/support', 'yellow']],
        ], ['status' => $data]);
    }

    public function kb(Request $request): View
    {
        $q = DB::table('kb_articles')->where('published', true)->whereIn('audience', ['public', 'customers']);
        if ($s = trim((string)$request->query('q', ''))) { $q->where(static fn($w) => $w->where('title', 'like', '%'.$s.'%')->orWhere('body', 'like', '%'.$s.'%')); }
        if ($c = $request->query('category')) { $q->where('category', $c); }
        $articles = $q->orderBy('sort_order')->orderBy('title')->get(['slug', 'title', 'category', 'audience', 'updated_at'])->all();
        $categories = DB::table('kb_articles')->where('published', true)->whereIn('audience', ['public', 'customers'])->distinct()->pluck('category')->sort()->values()->all();
        return $this->page('kb', [
            'eyebrow' => 'KNOWLEDGE BASE', 'title' => 'Help articles', 'lead' => 'Guides for hotspot and WLAN customers, reseller workspace admins and integrators. Search by keyword or browse by category.', 'crumb' => 'Help',
            'actions' => [['Still stuck? Open a ticket', '/client/dashboard', 'yellow'], ['Contact us', '/contact', 'ghost']],
        ], ['articles' => $articles, 'categories' => $categories, 'q' => (string)$request->query('q', ''), 'category' => (string)$request->query('category', '')]);
    }

    public function kbArticle(string $slug): View
    {
        $a = DB::table('kb_articles')->where('slug', $slug)->where('published', true)->whereIn('audience', ['public', 'customers'])->first();
        abort_unless($a, 404);
        $related = DB::table('kb_articles')->where('published', true)->whereIn('audience', ['public', 'customers'])->where('category', $a->category)->where('id', '<>', $a->id)->orderBy('sort_order')->limit(6)->get(['slug', 'title'])->all();
        return $this->page('kb-article', [
            'eyebrow' => strtoupper((string)($a->category ?: 'Help')), 'title' => (string)$a->title, 'lead' => 'Last updated '.optional($a->updated_at)->format('j M Y'), 'crumb' => 'Help', 'actions' => [['All articles', '/kb', 'ghost']],
        ], ['article' => $a, 'related' => $related]);
    }

    public function changelog(): View
    {
        $entries = DB::table('changelog_entries')->where('published', true)->orderByDesc('published_at')->orderByDesc('id')->limit(50)->get(['version', 'title', 'body', 'published_at'])->all();
        return $this->page('changelog', [
            'eyebrow' => 'WHAT\'S NEW', 'title' => 'Changelog', 'lead' => 'Every improvement shipped to the RemitOva billing platform, newest first.', 'crumb' => 'Changelog', 'actions' => [['Platform status', '/status', 'ghost']],
        ], ['entries' => $entries]);
    }

    /** Trust centre (AM.168): compliance evidence, regions, subprocessors, incidents, security disclosure. Same document as /api/public/ext/info. */
    public function trustCenter(): View
    {
        $doc = PublicTrust::document();
        return $this->page('trust-center', [
            'eyebrow' => 'TRUST CENTRE', 'title' => 'How we run the platform', 'lead' => 'Security, compliance evidence, where data lives and who processes it - the facts behind '.$doc['platform']['legal_name'].'.', 'crumb' => 'Trust centre',
            'actions' => [['Privacy centre', '/privacy-center', 'ghost'], ['Platform status', '/status', 'ghost']],
        ], ['doc' => $doc]);
    }

    /** Privacy centre (AM.168 + AM.169): retention schedule, data-subject rights and the request form. */
    public function privacyCenter(): View
    {
        $doc = PublicTrust::document();
        return $this->page('privacy-center', [
            'eyebrow' => 'PRIVACY CENTRE', 'title' => 'Your data, our obligations', 'lead' => 'What we keep, for how long and why, and how to ask for a copy, a correction or deletion.', 'crumb' => 'Privacy',
            'actions' => [['Make a request', '/privacy/request', 'yellow'], ['Privacy policy', '/privacy', 'ghost']],
        ], ['doc' => $doc]);
    }

    /** Data-subject request form (AM.169): posts to /api/public/ext/dsr and lands in the admin DSR queue. */
    public function privacyRequest(): View
    {
        $doc = PublicTrust::document();
        return $this->page('privacy-request', [
            'eyebrow' => 'DATA-SUBJECT REQUEST', 'title' => 'Request access, correction or deletion', 'lead' => 'Under the Data Protection Act 2019 (Kenya) and the GDPR you can ask for a copy of your data, a correction, deletion, restriction, objection or portability. We answer within 30 days.', 'crumb' => 'Privacy',
            'actions' => [['Privacy centre', '/privacy-center', 'ghost']],
        ], ['doc' => $doc, 'slug' => (string) request()->query('reseller', '')]);
    }

    /** Investor / partner view (AP.230): token-scoped, read-only takings and growth; no client personal data. */
    public function investor(string $token): View
    {
        $data = PublicTrust::investor($token);
        return $this->page('investor', [
            'eyebrow' => 'PARTNER VIEW', 'title' => $data['business'], 'lead' => 'Takings and growth for the last 30 days, shared by the operator through a link that can be revoked at any time.', 'crumb' => 'Investor view',
            'actions' => [['RemitOva', '/', 'ghost']],
        ], ['view' => $data]);
    }

    /** security.txt (RFC 9116, AM.170). */
    public function securityTxt()
    {
        return response(PublicTrust::securityTxt(), 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    /** Admin console manifest (AM.150): "Add to home screen" for the administrator's phone. */
    public function adminManifest()
    {
        return response()->json(PublicTrust::adminManifest())->withHeaders(['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600']);
    }

    private function page(string $view, array $hero, array $data): View
    {
        return view('pages.'.$view, $hero + $data + [
            'services' => SiteMenu::SERVICES, 'serviceMenu' => SiteMenu::serviceMenu(), 'site' => SiteContent::all(),
        ]);
    }
}
