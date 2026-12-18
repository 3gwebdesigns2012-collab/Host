<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RemitovaKnowledgeBaseController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate(['q' => 'nullable|string|max:100']);
        $tenantId = $this->tenantId();
        $query = DB::table('remitova_knowledge_articles')->where('status', 'published')
            ->whereNotNull('published_at')->where('published_at', '<=', now())
            ->where(function ($scope) use ($tenantId) {
                $scope->whereNull('tenant_id');
                if ($tenantId) $scope->orWhere('tenant_id', $tenantId);
            });
        $search = trim((string) ($data['q'] ?? ''));
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($matches) use ($like) {
                $matches->where('title', 'like', $like)->orWhere('summary', 'like', $like)->orWhere('body', 'like', $like);
            });
        }
        $articles = $query->orderBy('category')->orderByDesc('published_at')->paginate(20)->withQueryString();

        return view('remitova.knowledgebase.index', compact('articles', 'search'));
    }

    public function article(string $slug): View
    {
        $tenantId = $this->tenantId();
        $query = DB::table('remitova_knowledge_articles')->where('slug', $slug)->where('status', 'published')
            ->whereNotNull('published_at')->where('published_at', '<=', now())
            ->where(function ($scope) use ($tenantId) {
                $scope->whereNull('tenant_id');
                if ($tenantId) $scope->orWhere('tenant_id', $tenantId);
            });
        if ($tenantId) $query->orderByRaw('CASE WHEN tenant_id = ? THEN 0 ELSE 1 END', [$tenantId]);
        $article = $query->first();
        abort_unless($article, 404);

        return view('remitova.knowledgebase.article', compact('article'));
    }

    private function tenantId(): ?int
    {
        if (function_exists('current_tenant_id')) {
            $id = current_tenant_id();
            if ($id) return (int) $id;
        }
        $id = DB::table('tenants')->where('is_primary', true)->value('id');
        return $id ? (int) $id : null;
    }
}
