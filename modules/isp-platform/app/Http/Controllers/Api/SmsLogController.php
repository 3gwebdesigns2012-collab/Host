<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\CsvSanitizer;
use App\Services\Tenancy\ResellerTenantResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SmsLogController extends Controller
{
    private function query(Request $request)
    {
        $user=$request->user();
        abort_unless($user,401);
        $q=DB::table('sms_logs');
        if ($user->role === 'main_admin') { abort_unless(\App\Services\Platform\PlatformSettings::admin2faSatisfied($user->two_factor_enabled),403,'Main-admin access requires enrolled two-factor authentication'); }
        else {
            $tenant=app(ResellerTenantResolver::class)->resolve($request,['reseller','reseller_admin','owner','agent']);
            $q->where('reseller_id',$tenant);
        }
        if($request->filled('phone')) $q->where('recipient','like','%'.str_replace(['%','_'],['\\%','\\_'],$request->string('phone')->toString()).'%');
        foreach(['provider','status','type','campaign'] as $key) if($request->filled($key)) $q->where($key,$request->string($key)->toString());
        if($request->filled('from')) $q->whereDate('created_at','>=',$request->input('from'));
        if($request->filled('to')) $q->whereDate('created_at','<=',$request->input('to'));
        if($request->filled('from') && $request->filled('to')) abort_if((strtotime($request->input('to'))-strtotime($request->input('from')))/86400>365,422,'SMS log date ranges cannot exceed 366 calendar days.');
        return $q;
    }
    public function index(Request $request)
    {
        $data=$request->validate(['phone'=>'nullable|string|max:32','provider'=>'nullable|string|max:40','status'=>'nullable|string|max:40','type'=>'nullable|string|max:40','campaign'=>'nullable|string|max:120','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from','per_page'=>'sometimes|integer|min:1|max:100']);
        return $this->query($request)->select(['id','provider','recipient','campaign','status','type','cost_minor','created_at'])->orderByDesc('created_at')->orderByDesc('id')->paginate((int)$request->input('per_page',25))->appends($data);
    }
    public function export(Request $request)
    {
        $request->validate(['phone'=>'nullable|string|max:32','provider'=>'nullable|string|max:40','status'=>'nullable|string|max:40','type'=>'nullable|string|max:40','campaign'=>'nullable|string|max:120','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from']);
        $q=$this->query($request)->select(['id','provider','recipient','message','campaign','status','type','cost_minor','created_at'])->orderBy('id');
        return response()->streamDownload(function() use($q) {
            $out=fopen('php://output','w'); fputcsv($out,['id','provider','to','message','campaign','status','type','cost_minor','created_at']);
            foreach($q->cursor() as $row) fputcsv($out,CsvSanitizer::row([(string)$row->id,$row->provider,$row->recipient,$row->message,$row->campaign,$row->status,$row->type,$row->cost_minor,$row->created_at]));
            fclose($out);
        },'sms-logs.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }
}
