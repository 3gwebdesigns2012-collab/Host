<?php
namespace App\Services\Tenancy;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ResellerTenantResolver
{
    /** Resolve one active reseller membership for an authenticated reseller actor. */
    public function resolve(Request $request, array $allowedRoles = ['reseller','reseller_admin','owner']): int
    {
        $user=$request->user();
        abort_unless($user && in_array($user->role,$allowedRoles,true),403,'Reseller access is not permitted');
        $memberships=DB::table('reseller_members')->where('user_id',$user->id)->get(['reseller_id','role']);
        $requested=$request->header('X-Reseller-ID') ?? $request->query('reseller_id');
        if($requested!==null && $requested!=='') {
            abort_unless(ctype_digit((string)$requested),422,'Invalid reseller selection');
            $membership=$memberships->firstWhere('reseller_id',(int)$requested);
            abort_unless($membership,403,'You are not a member of the selected reseller');
        } else {
            abort_if($memberships->count()>1,409,'Select an active reseller using the X-Reseller-ID header.');
            $membership=$memberships->first();
        }
        $id=(int)($membership->reseller_id ?? 0);
        abort_unless($id && in_array($membership->role,['owner','admin','manager','reseller_admin','agent','viewer'],true),403,'No valid reseller membership is assigned');
        $reseller=DB::table('resellers')->where('id',$id)->first();
        abort_unless($reseller && in_array($reseller->status,['active','trial'],true) && \App\Services\Platform\ResellerSubscription::admits($reseller->subscription_ends_at),423,'Reseller subscription is inactive');
        return $id;
    }
}
