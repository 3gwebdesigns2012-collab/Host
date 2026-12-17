<?php
namespace App\Support;

final class ResellerRolePolicy
{
    private const ACCOUNT_MANAGER_ROLES=['reseller','reseller_admin','owner'];
    private const ACCOUNT_OPERATING_ROLES=['reseller','reseller_admin','owner','agent'];
    private const MEMBERSHIP_MANAGER_ROLES=['owner','admin','manager','reseller_admin'];
    private const MEMBERSHIP_OPERATING_ROLES=['owner','admin','manager','reseller_admin','agent'];

    public static function canOperate(string $accountRole, ?string $membershipRole): bool
    {
        return in_array($accountRole,self::ACCOUNT_OPERATING_ROLES,true)
            && in_array($membershipRole,self::MEMBERSHIP_OPERATING_ROLES,true);
    }

    public static function canManage(string $accountRole, ?string $membershipRole): bool
    {
        if ($membershipRole === 'owner') {
            return in_array($accountRole,self::ACCOUNT_OPERATING_ROLES,true);
        }

        return in_array($accountRole,self::ACCOUNT_MANAGER_ROLES,true)
            && in_array($membershipRole,self::MEMBERSHIP_MANAGER_ROLES,true);
    }
}
