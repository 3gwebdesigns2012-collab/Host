<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Routeros\RouterProvisioner;
use App\Services\Billing\TenantLimitService;
use App\Services\Billing\TrialGuard;
use App\Services\Tenancy\ResellerTenantResolver;
use App\Services\Billing\InvoiceService;
use App\Services\Notifications\Notifier;
use App\Support\CsvSanitizer;
use App\Support\ResellerRolePolicy;
use App\Services\Vouchers\VoucherCardSheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class VoucherController extends Controller
{
    private function tenant(Request $request): int
    {
        return app(ResellerTenantResolver::class)->resolve($request,['reseller','reseller_admin','owner','agent']);
    }
    private function assertOperator(Request $request,int $tenant): void
    {
        $user=$request->user(); $membershipRole=$user ? DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$user->id)->value('role') : null;
        abort_unless($user && ResellerRolePolicy::canOperate((string)$user->role,$membershipRole),403,'Your reseller membership does not permit voucher issuance.');
    }
    private function hashCode(string $code): string { return hash_hmac('sha256',strtoupper($code),(string)config('app.key')); }
    private function makeCode(): string { $alphabet='ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $code=''; for($i=0;$i<14;$i++) $code.=$alphabet[random_int(0,strlen($alphabet)-1)]; return $code; }
    private function voucherQuery(Request $request,int $tenant)
    {
        $f=$request->validate(['search'=>'nullable|string|max:120','status'=>'nullable|in:issued,redeemed,expired','package_id'=>'nullable|integer','from'=>'nullable|date','to'=>'nullable|date']);
        abort_if(!empty($f['from']) && !empty($f['to']) && strtotime($f['to'])<strtotime($f['from']),422,'The end date must be on or after the start date.');
        $q=DB::table('internet_vouchers as v')->join('internet_packages as p','p.id','=','v.internet_package_id')->where('v.reseller_id',$tenant)->whereColumn('p.reseller_id','v.reseller_id');
        if(!empty($f['search'])) { $term=$f['search']; $q->where(function($x) use($term){$x->where('v.code_suffix','like','%'.$term.'%')->orWhere('p.name','like','%'.$term.'%');}); }
        if(($f['status'] ?? null)==='expired') $q->where('v.status','issued')->whereNotNull('v.expires_at')->where('v.expires_at','<=',now());
        elseif(($f['status'] ?? null)==='issued') $q->where('v.status','issued')->where(function($x){$x->whereNull('v.expires_at')->orWhere('v.expires_at','>',now());});
        elseif(!empty($f['status'])) $q->where('v.status',$f['status']);
        if(!empty($f['package_id'])) $q->where('v.internet_package_id',$f['package_id']);
        if(!empty($f['from'])) $q->whereDate('v.created_at','>=',$f['from']);
        if(!empty($f['to'])) $q->whereDate('v.created_at','<=',$f['to']);
        return $q->select(['v.code_suffix','p.name as package','v.expires_at','v.redeemed_at','v.created_at'])->selectRaw("CASE WHEN v.status='issued' AND v.expires_at IS NOT NULL AND v.expires_at<=? THEN 'expired' ELSE v.status END AS status",[now()]);
    }

    public function index(Request $request)
    {
        $tenant=$this->tenant($request);
        return $this->voucherQuery($request,$tenant)->orderByDesc('v.created_at')->orderByDesc('v.id')->paginate(20)->appends($request->query());
    }
    public function export(Request $request)
    {
        $tenant=$this->tenant($request); $query=$this->voucherQuery($request,$tenant)->orderBy('v.created_at')->orderBy('v.id');
        return response()->streamDownload(static function() use($query) {
            $out=fopen('php://output','w'); fputcsv($out,['code_suffix','package','status','expires_at','redeemed_at','created_at']);
            foreach($query->cursor() as $voucher) { $row=[$voucher->code_suffix,$voucher->package,$voucher->status,$voucher->expires_at,$voucher->redeemed_at,$voucher->created_at]; $row=CsvSanitizer::row($row); fputcsv($out,$row); }
            fclose($out);
        },'vouchers.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }

    public function generate(Request $request)
    {
        $tenant=$this->tenant($request); $this->assertOperator($request,$tenant);
        $data=$request->validate(['package_id'=>'required|integer','quantity'=>'required|integer|min:1|max:100','expires_at'=>'nullable|date|after:now','format'=>'nullable|in:json,pdf','deliver_to'=>'nullable|string|max:32']);
        abort_if(!empty($data['deliver_to']) && (int)$data['quantity']!==1,422,'Deliver by SMS works for one voucher at a time.');
        $package=DB::table('internet_packages')->where('id',$data['package_id'])->where('reseller_id',$tenant)->where('enabled',true)->first(); abort_unless($package,404);
        $issued=[];
        DB::transaction(function() use($tenant,$data,$package,$request,&$issued) {
            for($i=0;$i<$data['quantity'];$i++) {
                $code=$this->makeCode();
                DB::table('internet_vouchers')->insert(['reseller_id'=>$tenant,'internet_package_id'=>$package->id,'code_hash'=>$this->hashCode($code),'code_suffix'=>substr($code,-4),'status'=>'issued','issued_by'=>$request->user()->id,'expires_at'=>$data['expires_at'] ?? null,'created_at'=>now(),'updated_at'=>now()]);
                $issued[]=['code'=>$code,'package'=>$package->name,'expires_at'=>$data['expires_at'] ?? null,'price_minor'=>(int)$package->price_minor,'validity_minutes'=>isset($package->validity_minutes)?(int)$package->validity_minutes:null];
            }
            DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'voucher.bulk_issued','subject_type'=>'internet_package','subject_id'=>(string)$package->id,'metadata'=>json_encode(['quantity'=>count($issued)]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        $billing=app(InvoiceService::class)->settings($tenant);
        $brand=(string)($billing['business_name'] ?? 'RemitOva');
        $support=trim((string)($billing['support_phone'] ?? ''));
        if(($data['format'] ?? null)==='pdf') {
            $sheet=new VoucherCardSheet();
            return response($sheet->render($issued,$brand,$support!==''?'Support: '.$support:'Help line: set support_phone in Billing settings'),201,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="voucher-cards.pdf"','Cache-Control'=>'no-store']);
        }
        $delivery=null;
        if(!empty($data['deliver_to'])) {
            $v=$issued[0];
            $delivery=app(Notifier::class)->send($tenant,'voucher_issued',['code'=>implode('-',str_split($v['code'],4)),'package'=>$v['package'],'validity'=>$v['validity_minutes']?$this->describeMinutes((int)$v['validity_minutes']):'','expires_at'=>$v['expires_at']],[$data['deliver_to']],'voucher_delivery');
        }
        return response()->json(['vouchers'=>$issued,'warning'=>'Voucher codes are shown once. Store or deliver them securely.','delivery'=>$delivery],201);
    }

    private function describeMinutes(int $minutes): string
    {
        if($minutes>=1440 && $minutes%1440===0) return ($minutes/1440).' day'.($minutes/1440===1?'':'s');
        if($minutes>=60 && $minutes%60===0) return ($minutes/60).' hour'.($minutes/60===1?'':'s');
        return $minutes.' min';
    }

    public function redeem(Request $request, string $slug, TenantLimitService $limits, RouterProvisioner $provisioner)
    {
        $data=$request->validate(['code'=>'required|string|min:10|max:24','phone'=>'required|string|min:7|max:32','name'=>'nullable|string|max:120','mac_address'=>'nullable|regex:/^[0-9a-fA-F]{2}(:[0-9a-fA-F]{2}){5}$/','device_id'=>'nullable|string|max:80']);
        [$reseller]=\App\Support\PortalSlug::resolve($slug); abort_unless($reseller && in_array($reseller->status,['active','trial'],true) && \App\Services\Platform\ResellerSubscription::admits($reseller->subscription_ends_at),404);
        $code=strtoupper(trim($data['code']));
        $result=DB::transaction(function() use($reseller,$data,$code,$request,$limits) {
            $voucher=DB::table('internet_vouchers')->where('reseller_id',$reseller->id)->where('code_hash',$this->hashCode($code))->lockForUpdate()->first();
            if(!$voucher || $voucher->status!=='issued' || ($voucher->expires_at && strtotime($voucher->expires_at)<=time())) return null;
            $package=DB::table('internet_packages')->where('id',$voucher->internet_package_id)->where('enabled',true)->first(); if(!$package) return null;
            app(TrialGuard::class)->assertEligible((int)$reseller->id,$package,$data['phone'],$data['mac_address'] ?? null,$data['device_id'] ?? null);
            $client=DB::table('isp_clients')->where('reseller_id',$reseller->id)->where('phone',$data['phone'])->first();
            if(!$client) { $limits->assertCan((int)$reseller->id,'clients'); $id=DB::table('isp_clients')->insertGetId(['reseller_id'=>$reseller->id,'name'=>$data['name'] ?? null,'phone'=>$data['phone'],'status'=>'active','mac_address'=>$data['mac_address'] ?? null,'created_at'=>now(),'updated_at'=>now()]); $client=DB::table('isp_clients')->where('id',$id)->first(); }
            elseif($client->status!=='active') DB::table('isp_clients')->where('id',$client->id)->update(['status'=>'active','updated_at'=>now()]);
            $reference='VCH-'.Str::upper(Str::random(18)); $token=Str::random(64);
            $paymentId=DB::table('billing_payments')->insertGetId(['reseller_id'=>$reseller->id,'isp_client_id'=>$client->id,'internet_package_id'=>$package->id,'provider'=>'voucher','reference'=>$reference,'amount_minor'=>$package->price_minor,'currency'=>$package->currency,'status'=>'succeeded','provider_metadata'=>json_encode(['voucher_id'=>$voucher->id]),'created_at'=>now(),'updated_at'=>now()]);
            $sessionId=DB::table('client_sessions')->insertGetId(['reseller_id'=>$reseller->id,'isp_client_id'=>$client->id,'billing_payment_id'=>$paymentId,'session_token_hash'=>hash('sha256',$token),'mac_address'=>$data['mac_address'] ?? $client->mac_address,'status'=>'active','paid_until'=>now()->addMinutes($package->validity_minutes),'created_at'=>now(),'updated_at'=>now()]);
            DB::table('internet_vouchers')->where('id',$voucher->id)->update(['status'=>'redeemed','client_id'=>$client->id,'redeemed_at'=>now(),'updated_at'=>now()]);
            DB::table('audit_events')->insert(['reseller_id'=>$reseller->id,'event'=>'voucher.redeemed','subject_type'=>'internet_voucher','subject_id'=>(string)$voucher->id,'metadata'=>json_encode(['client_id'=>$client->id,'payment_reference'=>$reference]),'ip_address'=>$request->ip(),'created_at'=>now()]);
            return ['token'=>$token,'reference'=>$reference,'package'=>$package->name,'paid_until'=>now()->addMinutes($package->validity_minutes)->toIso8601String(),'session_id'=>$sessionId,'trial'=>(bool)$package->is_trial,'package_id'=>(int)$package->id,'client_id'=>(int)$client->id,'payment_id'=>(int)$paymentId];
        });
        if(!$result) return response()->json(['message'=>'Voucher is invalid, expired, already used, or unavailable.'],422);
        // Permanent trial claim (round 4): once a trial voucher is redeemed on this number / device it can never be redeemed again.
        if($result['trial']) app(TrialGuard::class)->claim((int)$reseller->id,(object)['id'=>$result['package_id'],'is_trial'=>true],(string)$data['phone'],$data['mac_address'] ?? null,$data['device_id'] ?? null,'voucher',$result['payment_id'],$result['client_id'],(string)$result['reference']);
        $provisioner->syncSession((int)$result['session_id']);
        return response()->json(['status'=>'active','session_token'=>$result['token'],'payment_reference'=>$result['reference'],'package'=>$result['package'],'paid_until'=>$result['paid_until']],201);
    }
}
