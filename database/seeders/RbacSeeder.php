<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seeds the role-based portal architecture: default roles (spec §1.3),
 * {portal}.{module}.{action} permissions, role↔permission grants and a
 * backfill of role_user assignments from legacy users.role strings.
 */
class RbacSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('permissions')) {
            return;
        }

        $roleIds = [];
        foreach ((config('permissions.roles') ?? []) as $slug => $def) {
            $role = Role::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $def['name'],
                    'description' => $def['description'] ?? null,
                    'is_system' => true,
                ]
            );
            $roleIds[$slug] = (int) $role->id;
        }

        $permissionIds = [];
        foreach (PermissionCatalog::keys() as $key) {
            [$portal, $module] = array_pad(explode('.', $key, 3), 2, '');
            $permission = Permission::query()->updateOrCreate(
                ['slug' => $key],
                [
                    'group' => $portal.'.'.$module,
                    'name' => ucwords(str_replace(['.', '_'], ' ', $key)),
                ]
            );
            $permissionIds[$key] = (int) $permission->id;
        }

        // Wire role → permission grants from the config allow/deny lists.
        foreach ((config('permissions.roles') ?? []) as $slug => $def) {
            $roleId = $roleIds[$slug] ?? null;
            if ($roleId === null) {
                continue;
            }
            $granted = [];
            foreach ($permissionIds as $key => $permissionId) {
                if (PermissionCatalog::matches($def['allow'] ?? [], $def['deny'] ?? [], $key)) {
                    $granted[] = $permissionId;
                }
            }
            DB::table('role_permission')->where('role_id', $roleId)->delete();
            foreach ($granted as $permissionId) {
                DB::table('role_permission')->insert([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }

        // Backfill: attach the matching seeded role to users that have none.
        if (Schema::hasTable('users') && Schema::hasTable('role_user')) {
            $map = config('permissions.legacy_role_map', []);
            $assigned = DB::table('role_user')->pluck('user_id')->all();
            $users = DB::table('users')->whereNotIn('id', $assigned)->get(['id', 'role']);
            foreach ($users as $user) {
                $slug = $map[strtolower((string) $user->role)] ?? null;
                if ($slug === null || ! isset($roleIds[$slug])) {
                    continue;
                }
                DB::table('role_user')->insert([
                    'role_id' => $roleIds[$slug],
                    'user_id' => (int) $user->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
}
