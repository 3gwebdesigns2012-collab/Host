<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Extension\InsightService;
use App\Services\Extension\ProductEvents;
use App\Services\Tenancy\ResellerTenantResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

/**
 * Console insights (extended feature specification AK-AM, AN-AQ): GET /api/{admin|reseller}/insights/{key}.
 * Read-only; the document is computed per request and scoped to the asking workspace. Unknown keys are 404.
 */
final class ExtensionInsightController extends Controller
{
    public function admin(Request $request, string $key)
    {
        abort_unless(InsightService::knows($key, 'admin'), 404, 'Unknown insight.');
        $params = $request->query();
        unset($params['key']);
        $tenant = (int) ($params['tenant'] ?? 0);
        if ($tenant > 0) { abort_unless(DB::table('resellers')->where('id', $tenant)->exists(), 404, 'Unknown reseller.'); }
        try { ProductEvents::track(null, 'admin', 'insight.'.$key, 'open', '/admin'); } catch (\Throwable) {}
        return response()->json(InsightService::get($key, $tenant, 'admin', $params));
    }

    public function reseller(Request $request, string $key)
    {
        abort_unless(InsightService::knows($key, 'reseller'), 404, 'Unknown insight.');
        $tenantId = (int) app(ResellerTenantResolver::class)->resolve($request);
        $params = $request->query();
        unset($params['key'], $params['tenant']);
        ProductEvents::track($tenantId, 'reseller', 'insight.'.$key);
        return response()->json(InsightService::get($key, $tenantId, 'reseller', $params));
    }
}
