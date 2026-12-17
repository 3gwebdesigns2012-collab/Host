<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CmsPage;
use App\Support\HtmlSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Full CMS Page Builder with free TinyMCE Community Edition editor & complete SEO meta tags.
 */
class CmsPageController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $pages = CmsPage::query()
            ->when($q !== '', static fn ($query) => $query->where('title', 'like', "%{$q}%")->orWhere('slug', 'like', "%{$q}%")->orWhere('route_path', 'like', "%{$q}%"))
            ->orderByDesc('is_system')
            ->orderBy('sort_order')
            ->orderBy('title')
            ->paginate(20)->withQueryString();

        return view('admin.pages.index', compact('pages', 'q'));
    }

    public function create(): View
    {
        return view('admin.pages.form', ['page' => new CmsPage(['robots' => 'index, follow', 'is_published' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatePage($request);
        $slug = Str::slug(($data['slug'] ?? '') ?: $data['title']);
        $pageKey = Str::slug(($data['page_key'] ?? '') ?: $slug);

        $page = CmsPage::query()->create([
            ...$data,
            'page_key' => $pageKey,
            'slug' => $slug,
            'route_path' => ($data['route_path'] ?? '') ?: "/page/{$slug}",
            'content' => HtmlSanitizer::clean((string) ($data['content'] ?? '')),
            'sections' => $this->decodeSections($data['sections_json'] ?? null),
            'is_published' => $request->boolean('is_published'),
            'show_in_header' => $request->boolean('show_in_header'),
            'show_in_footer' => $request->boolean('show_in_footer'),
            'is_system' => false,
            'updated_by' => auth()->id(),
        ]);

        CmsPage::forgetKey($page->page_key);
        AuditLog::record('cms_page.created', "Created CMS page '{$page->title}' ({$page->route_path})", $page);

        return redirect()->route('admin.pages.edit', $page->id)->with('success', "CMS page '{$page->title}' created and saved!");
    }

    public function edit(int $id): View
    {
        $page = CmsPage::query()->findOrFail($id);

        return view('admin.pages.form', compact('page'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $page = CmsPage::query()->findOrFail($id);
        $data = $this->validatePage($request, $page->id);

        $oldKey = $page->page_key;
        $slug = $page->is_system ? $page->slug : Str::slug(($data['slug'] ?? '') ?: $data['title']);

        $page->update([
            'title' => $data['title'],
            'slug' => $slug,
            'subtitle' => $data['subtitle'] ?? null,
            'hero_image' => $data['hero_image'] ?? $page->hero_image,
            'content' => HtmlSanitizer::clean((string) ($data['content'] ?? '')),
            'sections' => $this->decodeSections($data['sections_json'] ?? null),
            'meta_title' => $data['meta_title'] ?? null,
            'meta_description' => $data['meta_description'] ?? null,
            'meta_keywords' => $data['meta_keywords'] ?? null,
            'og_title' => $data['og_title'] ?? null,
            'og_description' => $data['og_description'] ?? null,
            'og_image' => $data['og_image'] ?? null,
            'canonical_url' => $data['canonical_url'] ?? null,
            'robots' => ($data['robots'] ?? '') ?: 'index, follow',
            'is_published' => $request->boolean('is_published'),
            'show_in_header' => $request->boolean('show_in_header'),
            'show_in_footer' => $request->boolean('show_in_footer'),
            'sort_order' => (int) ($data['sort_order'] ?? $page->sort_order),
            'updated_by' => auth()->id(),
        ]);

        CmsPage::forgetKey($oldKey);
        CmsPage::forgetKey($page->page_key);
        AuditLog::record('cms_page.updated', "Updated CMS page '{$page->title}' content & SEO meta tags", $page);

        return back()->with('success', "Page '{$page->title}' content and SEO metadata saved!");
    }

    public function destroy(int $id): RedirectResponse
    {
        $page = CmsPage::query()->findOrFail($id);
        if ($page->is_system) {
            return back()->with('error', 'Core system routes cannot be deleted (you can edit their content or unpublish them).');
        }
        CmsPage::forgetKey($page->page_key);
        $page->delete();
        AuditLog::record('cms_page.deleted', "Deleted CMS page '{$page->title}'", $page);

        return redirect()->route('admin.pages.index')->with('success', 'Custom page deleted.');
    }

    private function decodeSections(?string $json): ?array
    {
        if ($json === null || trim($json) === '') return null;
        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : null;
    }

    protected function validatePage(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'title' => 'required|string|max:191',
            'slug' => 'nullable|string|max:160|unique:cms_pages,slug,'.($ignoreId ?? 'NULL'),
            'page_key' => 'nullable|string|max:120|unique:cms_pages,page_key,'.($ignoreId ?? 'NULL'),
            'route_path' => 'nullable|string|max:191',
            'subtitle' => 'nullable|string|max:500',
            'hero_image' => 'nullable|string|max:255',
            'content' => 'nullable|string',
            'sections_json' => 'nullable|json|max:30000',
            'meta_title' => 'nullable|string|max:191',
            'meta_description' => 'nullable|string|max:320',
            'meta_keywords' => 'nullable|string|max:500',
            'og_title' => 'nullable|string|max:191',
            'og_description' => 'nullable|string|max:320',
            'og_image' => 'nullable|string|max:255',
            'canonical_url' => 'nullable|url|max:255',
            'robots' => 'nullable|string|max:64',
            'sort_order' => 'nullable|integer|min:0|max:9999',
        ]);
    }
}
