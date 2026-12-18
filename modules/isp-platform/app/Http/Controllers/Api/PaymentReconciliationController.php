<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Payments\StatementReconciliationService;
use App\Services\Tenancy\ResellerTenantResolver;
use App\Support\ResellerRolePolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Reseller-side import of M-Pesa Paybill/Till statements to confirm manual payments. */
final class PaymentReconciliationController extends Controller
{
    private function tenant(Request $request): int
    {
        return app(ResellerTenantResolver::class)->resolve($request,['reseller','reseller_admin','owner']);
    }

    private function assertManager(Request $request): void
    {
        $user=$request->user(); $membershipRole=$user ? DB::table('reseller_members')->where('user_id',$user->id)->value('role') : null;
        abort_unless($user && ResellerRolePolicy::canManage((string)$user->role,$membershipRole),403,'Your account and reseller membership do not permit payment reconciliation.');
    }

    public function import(Request $request, StatementReconciliationService $reconciliation)
    {
        $tenant=$this->tenant($request); $this->assertManager($request);
        $data=$request->validate(['statement'=>'required|file|mimes:csv,txt,tsv|max:4096','dry_run'=>'sometimes|boolean']);
        $file=$request->file('statement');
        $content=(string)$file->getContent();
        abort_if(strlen($content)===0 || strlen($content)>4*1024*1024,422,'Statement file is empty or larger than 4 MB.');
        try { $result=$reconciliation->reconcile($tenant,$content,$file->getClientOriginalName(),(bool)($data['dry_run'] ?? false),$request->user()?->id,$request->ip()); }
        catch(\InvalidArgumentException $e) { return response()->json(['message'=>'Statement could not be parsed: '.$e->getMessage()],422); }
        return response()->json($result,$result['dry_run']?200:201);
    }

    public function history(Request $request)
    {
        return DB::table('payment_statement_imports')->where('reseller_id',$this->tenant($request))->orderByDesc('id')->paginate(20)->appends($request->query());
    }
}
