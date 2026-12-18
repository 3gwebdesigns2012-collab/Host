<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RemitovaKnowledgeController extends Controller
{
    public function index(): View
    {
        $tenantId = $this->tenantId();
        return view('admin.remitova.knowledge', [
            'articles' => DB::table('remitova_knowledge_articles')->where('tenant_id', $tenantId)
                ->latest('updated_at')->paginate(25),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedArticle($request);
        $tenantId = $this->tenantId();
        $slug = $this->uniqueSlug(($data['slug'] ?? '') ?: $data['title'], $tenantId);
        $now = now();
        $id = DB::transaction(function () use ($data, $tenantId, $slug, $now) {
            $id = DB::table('remitova_knowledge_articles')->insertGetId([
                'tenant_id' => $tenantId, 'author_id' => auth()->id(),
                'category' => trim($data['category']), 'title' => trim($data['title']), 'slug' => $slug,
                'summary' => isset($data['summary']) ? trim($data['summary']) : null,
                'body' => trim($data['body']), 'status' => $data['status'],
                'published_at' => $data['status'] === 'published' ? $now : null,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->audit('knowledge.article_created', $id, ['status' => $data['status'], 'slug' => $slug]);
            return $id;
        });

        return back()->with('success', 'Knowledge article created.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $data = $this->validatedArticle($request);
        $tenantId = $this->tenantId();
        $article = DB::table('remitova_knowledge_articles')->where('id', $id)->where('tenant_id', $tenantId)->first();
        abort_unless($article, 404);
        $slug = $this->uniqueSlug(($data['slug'] ?? '') ?: $data['title'], $tenantId, $id);
        DB::transaction(function () use ($data, $tenantId, $id, $slug) {
            $locked = DB::table('remitova_knowledge_articles')->where('id', $id)->where('tenant_id', $tenantId)->lockForUpdate()->first();
            abort_unless($locked, 404);
            DB::table('remitova_knowledge_articles')->where('id', $id)->where('tenant_id', $tenantId)->update([
                'category' => trim($data['category']), 'title' => trim($data['title']), 'slug' => $slug,
                'summary' => isset($data['summary']) ? trim($data['summary']) : null,
                'body' => trim($data['body']), 'status' => $data['status'],
                'published_at' => $data['status'] === 'published' ? ($locked->published_at ?: now()) : null,
                'updated_at' => now(),
            ]);
            $this->audit('knowledge.article_updated', $id, ['status' => $data['status'], 'slug' => $slug]);
        });

        return back()->with('success', 'Knowledge article updated.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $tenantId = $this->tenantId();
        $article = DB::table('remitova_knowledge_articles')->where('id', $id)->where('tenant_id', $tenantId)->first();
        abort_unless($article, 404);
        DB::transaction(function () use ($id, $tenantId) {
            $locked = DB::table('remitova_knowledge_articles')->where('id', $id)->where('tenant_id', $tenantId)->lockForUpdate()->first();
            abort_unless($locked, 404);
            $this->audit('knowledge.article_deleted', $id, ['slug' => $locked->slug]);
            DB::table('remitova_knowledge_articles')->where('id', $id)->where('tenant_id', $tenantId)->delete();
        });

        return back()->with('success', 'Knowledge article deleted.');
    }

    private function tenantId(): int
    {
        $tenantId = function_exists('current_tenant_id') ? current_tenant_id() : 1;
        abort_unless($tenantId, 404);
        return (int) $tenantId;
    }

    private function validatedArticle(Request $request): array
    {
        return $request->validate([
            'title' => 'required|string|min:3|max:180',
            'slug' => 'nullable|string|max:190',
            'category' => 'required|string|min:2|max:80',
            'summary' => 'nullable|string|max:600',
            'body' => 'required|string|min:10|max:100000',
            'status' => 'required|in:draft,published',
        ]);
    }

    private function uniqueSlug(string $value, int $tenantId, ?int $ignoreId = null): string
    {
        $base = Str::slug($value);
        if ($base === '') {
            abort(422, 'Provide a title that can produce a URL slug.');
        }
        $slug = Str::limit($base, 180, '');
        $suffix = 1;
        while (DB::table('remitova_knowledge_articles')->where('tenant_id', $tenantId)->where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))->exists()) {
            $tail = '-'.$suffix++;
            $slug = Str::limit($base, 190 - strlen($tail), '').$tail;
        }
        return $slug;
    }

    private function audit(string $action, int $id, array $metadata): void
    {
        if (! DB::getSchemaBuilder()->hasTable('remitova_audit_logs')) return;
        DB::table('remitova_audit_logs')->insert([
            'user_id' => auth()->id(),
            'tenant_id' => $this->tenantId(),
            'action' => $action, 'subject_type' => 'knowledge_article', 'subject_id' => $id,
            'ip_address' => request()->ip(), 'metadata' => json_encode($metadata),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
