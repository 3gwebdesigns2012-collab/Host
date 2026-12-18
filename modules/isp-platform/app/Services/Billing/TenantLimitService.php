<?php
namespace App\Services\Billing;

use Illuminate\Support\Facades\DB;

final class TenantLimitService
{
    private const TABLES=['clients'=>'isp_clients','sales_points'=>'sales_points','routers'=>'isp_routers'];
    public function assertCan(int $resellerId, string $resource, int $additional=1): void
    {
        $subscription=DB::table('platform_subscriptions')->where('reseller_id',$resellerId)->whereIn('status',['trial','active'])->orderByDesc('id')->first();
        $limits=[];
        if($subscription) $limits=json_decode((string)DB::table('platform_plans')->where('id',$subscription->platform_plan_id)->value('limits'),true) ?: [];
        $limit=(int)($limits[$resource] ?? match($resource){'clients'=>100,'sales_points'=>1,'routers'=>1,'sms_monthly'=>500,default=>PHP_INT_MAX});
        if(isset(self::TABLES[$resource])) $current=DB::table(self::TABLES[$resource])->where('reseller_id',$resellerId)->count();
        elseif($resource==='sms_monthly') $current=DB::table('sms_logs')->where('reseller_id',$resellerId)->where('created_at','>=',now()->subDays(30))->count();
        else return;
        abort_if($current+$additional>$limit,429,"Plan limit reached for $resource. Upgrade the platform subscription to continue.");
    }
}
