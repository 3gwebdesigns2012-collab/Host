<?php

namespace App\Support;

/**
 * Builds and evaluates {portal}.{module}.{action} permission keys for the
 * role-based portal architecture (roles seeded from config/permissions.php).
 */
class PermissionCatalog
{
    /** @var array<string, array{allow: string[], deny: string[]}>|null */
    private static ?array $roleGrants = null;

    /** @var list<string>|null */
    private static ?array $allKeys = null;

    /**
     * All concrete permission keys generated from the module/action catalog.
     *
     * @return list<string>
     */
    public static function keys(): array
    {
        if (self::$allKeys !== null) {
            return self::$allKeys;
        }

        $cfg = config('permissions', []);
        $keys = [];
        foreach (($cfg['modules'] ?? []) as $portal => $modules) {
            foreach ($modules as $module) {
                $actions = array_merge($cfg['actions'] ?? [], $cfg['extra_actions'][$portal.'.'.$module] ?? []);
                foreach ($actions as $action) {
                    $keys[] = $portal.'.'.$module.'.'.$action;
                }
            }
        }

        return self::$allKeys = array_values(array_unique($keys));
    }

    /**
     * Allow/deny wildcard patterns for a seeded role slug.
     *
     * @return array{allow: string[], deny: string[]}
     */
    public static function roleGrants(string $roleSlug): array
    {
        if (self::$roleGrants === null) {
            self::$roleGrants = [];
            foreach ((config('permissions.roles') ?? []) as $slug => $def) {
                self::$roleGrants[$slug] = [
                    'allow' => array_values($def['allow'] ?? []),
                    'deny' => array_values($def['deny'] ?? []),
                ];
            }
        }

        return self::$roleGrants[$roleSlug] ?? ['allow' => [], 'deny' => []];
    }

    /**
     * Evaluate a single permission key against allow/deny pattern lists.
     * Patterns support a trailing '*' wildcard (e.g. admin.*, admin.orders.*).
     *
     * @param  list<string>  $allow
     * @param  list<string>  $deny
     */
    public static function matches(array $allow, array $deny, string $key): bool
    {
        foreach ($deny as $pattern) {
            if (self::patternMatches($pattern, $key)) {
                return false;
            }
        }
        foreach ($allow as $pattern) {
            if (self::patternMatches($pattern, $key)) {
                return true;
            }
        }

        return false;
    }

    public static function patternMatches(string $pattern, string $key): bool
    {
        if ($pattern === '*') {
            return true;
        }
        if ($pattern === $key) {
            return true;
        }
        if (str_ends_with($pattern, '.*')) {
            $prefix = substr($pattern, 0, -1); // keep trailing dot: "admin."

            return str_starts_with($key, $prefix);
        }
        if (str_ends_with($pattern, '*')) {
            return str_starts_with($key, substr($pattern, 0, -1));
        }

        return false;
    }

    /**
     * Merge several grant sets (union of roles) into one allow/deny evaluation.
     *
     * @param  list<array{allow: list<string>, deny: list<string>}>  $grants
     */
    public static function anyMatch(array $grants, string $key): bool
    {
        // A key is granted when ANY role allows it and NO role denies it.
        // Deny wins only within the same role set evaluation: a deny in a role
        // that also allows the key blocks that role, but another role that
        // allows it without denying still grants (union semantics per spec).
        foreach ($grants as $grant) {
            if (self::matches($grant['allow'], $grant['deny'], $key)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string> portal slugs the user may enter
     */
    public static function portalsForUser(\App\Models\User $user): array
    {
        $portals = array_keys(config('permissions.portals', []));
        $accessible = [];
        foreach ($portals as $portal) {
            $probe = $portal === 'admin' ? 'admin.orders.view'
                : ($portal === 'client' ? 'client.orders.view'
                : $portal.'.'.($portal === 'sales' ? 'dashboard' : ($portal === 'technician' ? 'dashboard' : ($portal === 'reseller' ? 'dashboard' : ($portal === 'isp' ? 'dashboard' : ($portal === 'affiliate' ? 'dashboard' : 'dashboard')))))).'.view';
            if ($user->hasPermission($probe) || $user->hasPermission($portal.'.*')) {
                $accessible[] = $portal;
            }
        }

        return $accessible;
    }
}
