<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Billing\TenantLimitService;
use App\Services\Tenancy\ResellerTenantResolver;
use App\Support\ResellerRolePolicy;
use App\Services\Sms\AfricasTalkingService;
use App\Services\Sms\PlatformSmsProviderSelector;
use App\Services\Sms\VertextService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class SmsController extends Controller
{
    private function tenant(Request $r): int { return app(ResellerTenantResolver::class)->resolve($r); }
    private function assertOperator(Request $r,int $tenant): void
    {
        $user=$r->user(); $role=$user ? DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$user->id)->value('role') : null;
        abort_unless($user && ResellerRolePolicy::canOperate((string)$user->role,$role),403,'Your account and reseller membership do not permit sending SMS.');
    }
    private function assertManager(Request $r,int $tenant): void
    {
        $user=$r->user(); $role=$user ? DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$user->id)->value('role') : null;
        abort_unless($user && ResellerRolePolicy::canManage((string)$user->role,$role),403,'Your account and reseller membership do not permit SMS configuration changes.');
    }
    private function key(int $tenant): string { return 'reseller:'.$tenant; }
    private function admin(Request $r): void { abort_unless($r->user()?->role==='main_admin' && \App\Services\Platform\PlatformSettings::admin2faSatisfied($r->user()->two_factor_enabled),403); }
    public function settings(Request $request)
    {
        $tenant=$this->tenant($request);
        return DB::table('sms_provider_settings')->where('scope_key',$this->key($tenant))->select(['provider','enabled','is_active','updated_at'])->get();
    }
    public function save(Request $request, string $provider)
    {
        $tenant=$this->tenant($request); $this->assertManager($request,$tenant); abort_unless(in_array($provider,['vertext','africas_talking'],true),404);
        $d=$request->validate(['credentials'=>'required|array','credentials.api_key'=>'required|string|min:8|max:512','credentials.username'=>'nullable|string|max:120','credentials.sender_id'=>'nullable|string|max:40']);
        if($provider==='africas_talking' && empty($d['credentials']['username'])) return response()->json(['message'=>'Africa\'s Talking username is required'],422);
        $scope=$this->key($tenant); $existing=DB::table('sms_provider_settings')->where('scope_key',$scope)->where('provider',$provider)->first();
        $active=$existing ? (bool)$existing->is_active : !DB::table('sms_provider_settings')->where('scope_key',$scope)->where('is_active',true)->exists();
        DB::table('sms_provider_settings')->updateOrInsert(['scope_key'=>$scope,'provider'=>$provider],['credentials_encrypted'=>Crypt::encryptString(json_encode($d['credentials'],JSON_THROW_ON_ERROR)),'enabled'=>true,'is_active'=>$active,'updated_by'=>$request->user()->id,'updated_at'=>now(),'created_at'=>now()]);
        DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'sms.provider_configured','subject_type'=>'sms_provider_settings','subject_id'=>$provider,'metadata'=>json_encode(['provider'=>$provider]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        return response()->json(['provider'=>$provider,'enabled'=>true,'active'=>$active]);
    }
    public function activate(Request $request)
    {
        $tenant=$this->tenant($request); $this->assertManager($request,$tenant); $d=$request->validate(['provider'=>'required|in:vertext,africas_talking']); $scope=$this->key($tenant);
        abort_unless(DB::table('sms_provider_settings')->where('scope_key',$scope)->where('provider',$d['provider'])->where('enabled',true)->exists(),422,'Configure the sender before activating it');
        DB::transaction(function() use($request,$tenant,$scope,$d){DB::table('sms_provider_settings')->where('scope_key',$scope)->update(['is_active'=>false,'updated_at'=>now()]);DB::table('sms_provider_settings')->where('scope_key',$scope)->where('provider',$d['provider'])->update(['is_active'=>true,'updated_at'=>now()]);DB::table('audit_events')->insert(['reseller_id'=>$tenant,'actor_id'=>$request->user()->id,'event'=>'sms.active_sender_changed','subject_type'=>'sms_provider_settings','subject_id'=>$d['provider'],'metadata'=>json_encode(['provider'=>$d['provider']]),'ip_address'=>$request->ip(),'created_at'=>now()]);});
        return response()->json(['active_sender'=>$d['provider']]);
    }
    public function platformSettings(Request $request)
    {
        $this->admin($request);
        return DB::table('sms_provider_settings')->where('scope_key','platform')->whereIn('provider',PlatformSmsProviderSelector::PROVIDERS)
            ->select(['provider','enabled','is_active','updated_at'])->orderBy('provider')->get();
    }
    public function savePlatform(Request $request, string $provider)
    {
        $this->admin($request); abort_unless(in_array($provider,['vertext','africas_talking'],true),404);
        $d=$request->validate(['credentials'=>'required|array','credentials.api_key'=>'required|string|min:8|max:512','credentials.username'=>'nullable|string|max:120','credentials.sender_id'=>'nullable|string|max:40']);
        if($provider==='africas_talking' && empty($d['credentials']['username'])) return response()->json(['message'=>'Africa\'s Talking username is required'],422);
        $existing=DB::table('sms_provider_settings')->where('scope_key','platform')->where('provider',$provider)->first();
        $active=$existing ? (bool)$existing->is_active : false;
        if(!$active) $active=!DB::table('sms_provider_settings')->where('scope_key','platform')->where('enabled',true)->where('is_active',true)->exists();
        DB::table('sms_provider_settings')->updateOrInsert(['scope_key'=>'platform','provider'=>$provider],['credentials_encrypted'=>Crypt::encryptString(json_encode($d['credentials'],JSON_THROW_ON_ERROR)),'enabled'=>true,'is_active'=>$active,'updated_by'=>$request->user()->id,'updated_at'=>now(),'created_at'=>now()]);
        DB::table('audit_events')->insert(['actor_id'=>$request->user()->id,'event'=>'sms.platform_provider_configured','subject_type'=>'sms_provider_settings','subject_id'=>$provider,'metadata'=>json_encode(['provider'=>$provider]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        return response()->json(['provider'=>$provider,'active'=>$active]);
    }
    public function activatePlatform(Request $request)
    {
        $this->admin($request);
        $d=$request->validate([
            'providers'=>'sometimes|required|array|min:1|max:2',
            'providers.*'=>'required|in:vertext,africas_talking|distinct',
            // Accept the former single-provider payload for callers that have not upgraded yet.
            'provider'=>'required_without:providers|in:vertext,africas_talking',
        ]);
        $providers=array_values($d['providers'] ?? [$d['provider']]);
        $selectionMode=count($providers)>1 ? 'random' : 'single';

        DB::transaction(function() use($request,$providers,$selectionMode){
            $configured=DB::table('sms_provider_settings')->where('scope_key','platform')->where('enabled',true)
                ->whereIn('provider',$providers)->lockForUpdate()->pluck('provider')->all();
            abort_unless(count(array_diff($providers,$configured))===0,422,'Configure every selected provider before activating it');

            DB::table('sms_provider_settings')->where('scope_key','platform')->whereIn('provider',PlatformSmsProviderSelector::PROVIDERS)
                ->update(['is_active'=>false,'updated_at'=>now()]);
            DB::table('sms_provider_settings')->where('scope_key','platform')->whereIn('provider',$providers)
                ->update(['is_active'=>true,'updated_at'=>now()]);
            DB::table('audit_events')->insert(['actor_id'=>$request->user()->id,'event'=>'sms.platform_sender_changed','subject_type'=>'sms_provider_settings',
                'subject_id'=>implode(',',$providers),'metadata'=>json_encode(['providers'=>$providers,'selection_mode'=>$selectionMode]),
                'ip_address'=>$request->ip(),'created_at'=>now()]);
        });

        return response()->json([
            'active_senders'=>$providers,
            'active_sender'=>count($providers)===1 ? $providers[0] : null,
            'selection_mode'=>$selectionMode,
        ]);
    }
    public function platformBalance(Request $request, VertextService $vertext, AfricasTalkingService $at)
    {
        $this->admin($request);
        $settings=DB::table('sms_provider_settings')->where('scope_key','platform')
            ->whereIn('provider',PlatformSmsProviderSelector::PROVIDERS)->get()->keyBy('provider');
        $names=['vertext'=>'Vertext','africas_talking'=>"Africa's Talking"];
        $balances=[];

        foreach(PlatformSmsProviderSelector::PROVIDERS as $provider){
            $setting=$settings->get($provider);
            $configured=$setting!==null && (bool)$setting->enabled;
            $entry=[
                'provider'=>$provider,'name'=>$names[$provider],'configured'=>$configured,
                'active'=>$configured && (bool)$setting->is_active,'status'=>$configured?'pending':'not_configured',
                'balance'=>null,'message'=>$configured?null:'Save and enable this provider to check its balance.',
            ];
            if(!$configured){$balances[]=$entry;continue;}

            try{
                $credentials=json_decode(Crypt::decryptString((string)$setting->credentials_encrypted),true) ?: [];
                if($provider==='vertext'){
                    $key=trim((string)($credentials['api_key'] ?? ''));
                    if($key==='') throw new \RuntimeException('Vertext API key is missing');
                    $result=$vertext->balance($key);
                }else{
                    $result=$at->balance($credentials);
                }
                $balance=$this->extractBalance($result);
                if($balance===null){
                    $entry['status']='unavailable';
                    $entry['message']='The provider did not return a recognizable balance value.';
                }else{
                    $entry['status']='success';
                    $entry['balance']=$balance;
                }
            }catch(\Throwable $e){
                report($e);
                $entry['status']='error';
                $entry['message']='Balance could not be retrieved. Check the provider credentials and try again.';
            }
            $balances[]=$entry;
        }

        return response()->json(['providers'=>$balances,'checked_at'=>now()->toIso8601String()]);
    }

    private function extractBalance(mixed $value): ?string
    {
        if(is_int($value) || is_float($value) || is_string($value)){
            $label=trim((string)$value);
            return $label!=='' ? $label : null;
        }
        if(!is_array($value)) return null;

        foreach(['balance','wallet_balance','available_balance','available','credits','amount','value'] as $key){
            if(!array_key_exists($key,$value)) continue;
            $candidate=$value[$key];
            if(is_int($candidate) || is_float($candidate) || is_string($candidate)){
                $label=trim((string)$candidate);
                if($label!=='') return $label;
            }
            if(is_array($candidate)){
                $amount=$candidate['amount'] ?? $candidate['value'] ?? null;
                if(is_int($amount) || is_float($amount) || is_string($amount)){
                    $amount=trim((string)$amount);
                    if($amount!==''){
                        $currency=trim((string)($candidate['currency'] ?? ''));
                        return $currency!=='' ? $currency.' '.$amount : $amount;
                    }
                }
                $nested=$this->extractBalance($candidate);
                if($nested!==null) return $nested;
            }
        }
        foreach($value as $nestedValue){
            if(is_array($nestedValue)){
                $nested=$this->extractBalance($nestedValue);
                if($nested!==null) return $nested;
            }
        }
        return null;
    }
    public function platformTest(Request $request, VertextService $vertext, AfricasTalkingService $at, PlatformSmsProviderSelector $platformSenders)
    {
        $this->admin($request); $d=$request->validate(['to'=>'required|string|min:7|max:32','message'=>'sometimes|string|max:300']);
        $setting=$platformSenders->randomActivePlatformSender(); abort_unless($setting,422,'No platform sender is active');
        $credentials=json_decode(Crypt::decryptString($setting->credentials_encrypted),true) ?: []; $message=$d['message'] ?? 'RemitOva platform SMS test.';
        $result=$setting->provider==='vertext' ? $vertext->send($d['to'],$message,'single',null,(string)($credentials['api_key'] ?? '')) : $at->send($credentials,[$d['to']],$message,'Platform test',null);
        return response()->json(['sent'=>true,'provider'=>$setting->provider,'result'=>$result]);
    }
    public function send(Request $request, VertextService $vertext, AfricasTalkingService $at, TenantLimitService $limits, PlatformSmsProviderSelector $platformSenders)
    {
        $tenant=$this->tenant($request); $this->assertOperator($request,$tenant); $d=$request->validate(['to'=>'required|array|min:1|max:500','to.*'=>'required|string|min:7|max:32','message'=>'required|string|max:1000','campaign'=>'nullable|string|max:120']);
        $limits->assertCan($tenant,'sms_monthly',count($d['to']));
        $setting=DB::table('sms_provider_settings')->where('scope_key',$this->key($tenant))->where('enabled',true)->where('is_active',true)->first();
        if(!$setting) $setting=$platformSenders->randomActivePlatformSender();
        abort_unless($setting,422,'Configure and activate an SMS provider first');
        $credentials=json_decode(Crypt::decryptString($setting->credentials_encrypted),true) ?: [];
        try {
            if($setting->provider==='vertext') {
                if(count($d['to'])===1) $result=$vertext->send($d['to'][0],$d['message'],'single',$tenant,(string)($credentials['api_key'] ?? ''));
                else $result=$vertext->bulk($d['to'],$d['message'],$d['campaign'] ?? '',$tenant,(string)($credentials['api_key'] ?? ''));
            } else $result=$at->send($credentials,$d['to'],$d['message'],$d['campaign'] ?? null,$tenant);
            return response()->json(['provider'=>$setting->provider,'accepted'=>true,'result'=>$result],202);
        } catch(\Throwable $e) { report($e); return response()->json(['message'=>'SMS delivery failed; check the SMS ledger and provider settings.'],502); }
    }
}
