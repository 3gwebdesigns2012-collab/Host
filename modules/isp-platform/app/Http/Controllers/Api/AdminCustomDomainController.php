<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Platform\AuditHashChain;
use App\Support\CustomDomain;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Platform administration of add-on domains: see every domain with its reseller and portal, suspend or resume a
 * domain, and re-run the DNS / HTTPS check. White-label licences stay in the generic record set
 * (/api/admin/records/whitelabel-licenses).
 */
final class AdminCustomDomainController extends Controller
{
    private function audit(Request $request, string $event, int $id, array $meta = []): void
    {
        AuditHashChain::record(['reseller_id' => null, 'actor_id' => (int) $request->user()->id, 'event' => $event, 'subject_type' => 'custom_domain',
            'subject_id' => (string) $id, 'metadata' => json_encode($meta), 'ip_address' => $request->ip()]);
    }

    public function index()
    {
        $rows = DB::table('custom_domains as d')->join('resellers as r', 'r.id', '=', 'd.reseller_id')
            ->leftJoin('sales_points as sp', 'sp.id', '=', 'd.sales_point_id')
            ->orderByDesc('d.id')->limit(500)
            ->get(['d.*', 'r.name as reseller_name', 'r.slug as reseller_slug', 'r.status as reseller_status', 'sp.name as portal_name', 'sp.slug as portal_slug']);
        $list = $rows->map(static fn ($r) => CustomDomain::present($r) + [
            'reseller_name' => (string) $r->reseller_name, 'reseller_slug' => (string) $r->reseller_slug, 'reseller_status' => (string) $r->reseller_status,
            'portal_name' => $r->portal_name !== null ? (string) $r->portal_name : null, 'portal_slug' => $r->portal_slug !== null ? (string) $r->portal_slug : null,
        ])->all();
        return response()->json([
            'rows' => $list, 'cname_target' => CustomDomain::cnameTarget(),
            'summary' => [
                'total' => count($list),
                'verified' => count(array_filter($list, static fn ($r) => $r['verified_at'] !== null)),
                'live' => count(array_filter($list, static fn ($r) => $r['live_at'] !== null)),
                'suspended' => count(array_filter($list, static fn ($r) => $r['suspended_at'] !== null)),
            ],
        ]);
    }

    public function suspend(Request $request, int $id)
    {
        $row = DB::table('custom_domains')->where('id', $id)->first(['id', 'domain']);
        abort_unless($row, 404);
        DB::table('custom_domains')->where('id', $id)->update(['suspended_at' => now(), 'updated_at' => now()]);
        CustomDomain::forget((string) $row->domain);
        $this->audit($request, 'custom_domain.suspended', $id, ['domain' => $row->domain]);
        return response()->json(['id' => $id, 'suspended' => true, 'message' => $row->domain.' now shows a notice instead of the portal.']);
    }

    public function resume(Request $request, int $id)
    {
        $row = DB::table('custom_domains')->where('id', $id)->first(['id', 'domain']);
        abort_unless($row, 404);
        DB::table('custom_domains')->where('id', $id)->update(['suspended_at' => null, 'updated_at' => now()]);
        CustomDomain::forget((string) $row->domain);
        $this->audit($request, 'custom_domain.resumed', $id, ['domain' => $row->domain]);
        return response()->json(['id' => $id, 'suspended' => false, 'message' => $row->domain.' serves its portal again.']);
    }

    public function probe(int $id)
    {
        $row = DB::table('custom_domains')->where('id', $id)->first(['id', 'domain', 'verified_at']);
        abort_unless($row, 404);
        $probe = CustomDomain::probe((string) $row->domain);
        if ($row->verified_at !== null) { CustomDomain::applyProbe($id, $probe); }
        return response()->json(['id' => $id, 'probe' => $probe]);
    }
}
