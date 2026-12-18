<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AdminCatalogController extends Controller
{
    private function authorizeAdmin(Request $request): void { abort_unless($request->user()?->role === 'main_admin' && \App\Services\Platform\PlatformSettings::admin2faSatisfied($request->user()->two_factor_enabled),403,'Main-admin access requires enrolled two-factor authentication'); }
    public function index(Request $request)
    {
        $this->authorizeAdmin($request);
        return DB::table('payment_method_catalog')->orderBy('category')->orderBy('name')->paginate(50);
    }
    public function toggle(Request $request, int $id)
    {
        $this->authorizeAdmin($request);
        $data=$request->validate(['globally_enabled'=>'required|boolean']);
        $method=DB::table('payment_method_catalog')->where('id',$id)->first(); abort_unless($method,404);
        DB::transaction(function() use($request,$method,$data) {
            DB::table('payment_method_catalog')->where('id',$method->id)->update(['globally_enabled'=>$data['globally_enabled'],'updated_at'=>now()]);
            DB::table('audit_events')->insert(['actor_id'=>$request->user()->id,'event'=>'payment_method.global_switch','subject_type'=>'payment_method_catalog','subject_id'=>(string)$method->id,'metadata'=>json_encode(['code'=>$method->code,'enabled'=>(bool)$data['globally_enabled']]),'ip_address'=>$request->ip(),'created_at'=>now()]);
        });
        return response()->json(['code'=>$method->code,'globally_enabled'=>(bool)$data['globally_enabled']]);
    }
}
