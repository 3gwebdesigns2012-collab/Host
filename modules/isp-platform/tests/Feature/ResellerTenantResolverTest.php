<?php
namespace Tests\Feature;

use App\Models\User;
use App\Services\Tenancy\ResellerTenantResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class ResellerTenantResolverTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        $id=DB::table('users')->insertGetId(['name'=>'Tenant test','email'=>'tenant-test@example.invalid','role'=>'reseller','password'=>Hash::make('unused-test-password'),'created_at'=>now(),'updated_at'=>now()]);
        return User::findOrFail($id);
    }
    private function reseller(string $slug,string $status='active',?string $endsAt=null): int
    {
        return (int)DB::table('resellers')->insertGetId(['name'=>$slug,'slug'=>$slug,'status'=>$status,'subscription_ends_at'=>$endsAt,'created_at'=>now(),'updated_at'=>now()]);
    }
    private function membership(int $resellerId,int $userId,string $role='owner'): void
    {
        DB::table('reseller_members')->insert(['reseller_id'=>$resellerId,'user_id'=>$userId,'role'=>$role,'permissions'=>json_encode([]),'created_at'=>now(),'updated_at'=>now()]);
    }
    private function requestFor(User $user,?int $resellerId=null): Request
    {
        $request=Request::create('/api/reseller/summary','GET'); $request->setUserResolver(fn()=>$user);
        if($resellerId!==null) $request->headers->set('X-Reseller-ID',(string)$resellerId);
        return $request;
    }
    public function test_multi_workspace_actor_must_select_a_member_workspace(): void
    {
        $user=$this->user(); $a=$this->reseller('tenant-a'); $b=$this->reseller('tenant-b');
        $this->membership($a,$user->id); $this->membership($b,$user->id,'manager');
        try { app(ResellerTenantResolver::class)->resolve($this->requestFor($user)); }
        catch(HttpExceptionInterface $e) { self::assertSame(409,$e->getStatusCode()); return; }
        self::fail('Expected a workspace selection conflict.');
    }
    public function test_explicit_workspace_is_resolved_only_from_the_actors_memberships(): void
    {
        $user=$this->user(); $a=$this->reseller('tenant-a'); $b=$this->reseller('tenant-b'); $outsider=$this->reseller('tenant-outsider');
        $this->membership($a,$user->id); $this->membership($b,$user->id,'manager');
        self::assertSame($b,app(ResellerTenantResolver::class)->resolve($this->requestFor($user,$b)));
        try { app(ResellerTenantResolver::class)->resolve($this->requestFor($user,$outsider)); }
        catch(HttpExceptionInterface $e) { self::assertSame(403,$e->getStatusCode()); return; }
        self::fail('Expected an unauthorized workspace selection to be denied.');
    }
    public function test_expired_reseller_workspace_is_locked(): void
    {
        // Ended yesterday: still inside the 72 h grace period (Settings → Lifecycle), so the workspace stays open.
        $user=$this->user(); $grace=$this->reseller('tenant-grace','active',now()->subDay()->toDateTimeString()); $this->membership($grace,$user->id);
        self::assertSame($grace,app(ResellerTenantResolver::class)->resolve($this->requestFor($user,$grace)));
        // Grace period over: locked.
        $expired=$this->reseller('tenant-expired','active',now()->subHours(100)->toDateTimeString()); $this->membership($expired,$user->id);
        try { app(ResellerTenantResolver::class)->resolve($this->requestFor($user,$expired)); }
        catch(HttpExceptionInterface $e) { self::assertSame(423,$e->getStatusCode()); return; }
        self::fail('Expected an expired reseller subscription to be locked.');
    }
}
