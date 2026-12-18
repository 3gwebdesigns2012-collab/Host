<?php
namespace Tests\Unit;

use App\Support\ResellerRolePolicy;
use PHPUnit\Framework\TestCase;

final class ResellerRolePolicyTest extends TestCase
{
    public function test_owner_and_reseller_admin_memberships_can_manage(): void
    {
        self::assertTrue(ResellerRolePolicy::canManage('reseller','owner'));
        self::assertTrue(ResellerRolePolicy::canManage('reseller_admin','admin'));
        self::assertTrue(ResellerRolePolicy::canManage('owner','manager'));
        self::assertTrue(ResellerRolePolicy::canManage('agent','owner'));
    }

    public function test_agent_membership_cannot_manage_even_with_manager_account_role(): void
    {
        self::assertFalse(ResellerRolePolicy::canManage('reseller','agent'));
        self::assertFalse(ResellerRolePolicy::canManage('reseller_admin','agent'));
    }

    public function test_manager_membership_does_not_upgrade_an_agent_account(): void
    {
        self::assertFalse(ResellerRolePolicy::canManage('agent','manager'));
    }

    public function test_operational_actions_are_available_to_agents_but_not_viewers(): void
    {
        self::assertTrue(ResellerRolePolicy::canOperate('agent','agent'));
        self::assertTrue(ResellerRolePolicy::canOperate('reseller','agent'));
        self::assertFalse(ResellerRolePolicy::canOperate('reseller','viewer'));
    }

    public function test_missing_or_unknown_membership_role_is_denied(): void
    {
        self::assertFalse(ResellerRolePolicy::canManage('reseller',null));
        self::assertFalse(ResellerRolePolicy::canManage('reseller','superuser'));
    }
}
