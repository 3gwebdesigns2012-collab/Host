<?php
namespace App\Http\Middleware;

use App\Services\Tenancy\ResellerTenantResolver;
use App\Support\ResellerRolePolicy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class EnsureResellerRole
{
    public function handle(Request $request, Closure $next, string $minimum='operator'): Response
    {
        $user=$request->user(); abort_unless($user,401);
        $tenant=app(ResellerTenantResolver::class)->resolve($request,['reseller','reseller_admin','owner','agent']);
        $membership=DB::table('reseller_members')->where('reseller_id',$tenant)->where('user_id',$user->id)->first(['role']);
        abort_unless($membership,403,'No reseller membership is assigned');
        $allowed=$minimum==='manager'
            ? ResellerRolePolicy::canManage((string)$user->role,$membership->role)
            : ResellerRolePolicy::canOperate((string)$user->role,$membership->role);
        abort_unless($allowed,403,'Your reseller membership does not permit this action.');
        return $next($request);
    }
}
