<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Platform\AuditHashChain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * SCIM v2 provisioning (extended feature specification AM.163): an identity provider manages the console users of one
 * reseller (or of the platform, when the directory has no tenant) with a bearer token issued by the main admin.
 * Users map to `users` + `reseller_members`; Groups map to the reseller itself with its members.
 */
final class ScimController extends Controller
{
    private const SCHEMA_USER = 'urn:ietf:params:scim:schemas:core:2.0:User';
    private const SCHEMA_GROUP = 'urn:ietf:params:scim:schemas:core:2.0:Group';
    private const SCHEMA_LIST = 'urn:ietf:params:scim:api:messages:2.0:ListResponse';
    private const SCHEMA_PATCH = 'urn:ietf:params:scim:api:messages:2.0:PatchOp';
    private const SCHEMA_ERROR = 'urn:ietf:params:scim:api:messages:2.0:Error';

    /** Bearer token → enabled directory row (token compared as a SHA-256 hash; the clear token is never stored). */
    private function directory(Request $request): object
    {
        $header = (string)$request->header('Authorization', '');
        abort_unless(preg_match('/^Bearer\s+(scim_[A-Za-z0-9]{20,})$/i', $header, $m), 401, 'Missing or malformed SCIM bearer token.');
        $dir = DB::table('scim_directories')->where('token_hash', hash('sha256', $m[1]))->where('enabled', true)->whereNull('deleted_at')->first();
        abort_unless($dir, 401, 'Unknown or disabled SCIM directory.');
        return $dir;
    }

    private function error(int $status, string $message): JsonResponse
    {
        return response()->json(['schemas' => [self::SCHEMA_ERROR], 'status' => $status, 'detail' => $message], $status);
    }

    private function scope(object $dir): \Illuminate\Database\Query\Builder
    {
        $tenant = (int)($dir->tenant ?? 0);
        // tenant > 0: the reseller's members; tenant 0: platform administrators.
        return $tenant > 0
            ? DB::table('users')->whereIn('id', DB::table('reseller_members')->select('user_id')->where('reseller_id', $tenant))
            : DB::table('users')->whereIn('role', ['main_admin', 'admin']);
    }

    /**
     * Users this directory may see and manage: the tenant's current members plus every user the directory itself
     * provisioned (audit rows scim.user_*). Deactivation removes the membership row, so a scope-only lookup made a
     * deactivated user vanish from the directory and it could never be re-activated (PATCH active=true answered 404).
     */
    private function managed(object $dir): \Illuminate\Database\Query\Builder
    {
        $tenant = (int)($dir->tenant ?? 0);
        // subject_id is a string column: cast it so the comparison against users.id stays numeric.
        $provisioned = DB::table('audit_events')->selectRaw('CAST(subject_id AS UNSIGNED)')
            ->where('reseller_id', $tenant > 0 ? $tenant : null)->where('subject_type', 'user')
            ->whereIn('event', ['scim.user_created', 'scim.user_patched', 'scim.user_deactivated']);
        return DB::table('users')->where(function ($q) use ($dir, $provisioned) {
            $q->whereIn('id', $this->scope($dir)->select('id'))->orWhereIn('id', $provisioned);
        });
    }

    /** The membership role the directory last recorded for a user, so deactivate -> reactivate cannot silently promote. */
    private function lastMemberRole(object $dir, int $userId): ?string
    {
        $tenant = (int)($dir->tenant ?? 0);
        $rows = DB::table('audit_events')->where('reseller_id', $tenant > 0 ? $tenant : null)
            ->where('subject_type', 'user')->where('subject_id', (string)$userId)
            ->whereIn('event', ['scim.user_created', 'scim.user_patched', 'scim.user_deactivated'])
            ->orderByDesc('id')->limit(50)->get(['metadata']);
        foreach ($rows as $r) {
            $role = strtolower((string)(json_decode((string)$r->metadata, true)['member_role'] ?? ''));
            if (in_array($role, ['owner', 'manager', 'operator', 'agent'], true)) { return $role; }
        }
        return null;
    }

    private function userResource(object $u, object $dir): array
    {
        $tenant = (int)($dir->tenant ?? 0);
        $role = $tenant > 0 ? (string)DB::table('reseller_members')->where('user_id', $u->id)->where('reseller_id', $tenant)->value('role') : (string)$u->role;
        $active = $tenant > 0 ? DB::table('reseller_members')->where('user_id', $u->id)->where('reseller_id', $tenant)->exists() : true;
        $parts = preg_split('/\s+/', trim((string)$u->name)) ?: [];
        return [
            'schemas' => [self::SCHEMA_USER], 'id' => (string)$u->id, 'externalId' => (string)$u->id, 'userName' => (string)$u->email,
            'name' => ['formatted' => (string)$u->name, 'givenName' => $parts[0] ?? '', 'familyName' => implode(' ', array_slice($parts, 1))],
            'displayName' => (string)$u->name, 'phoneNumbers' => $u->phone ? [['value' => (string)$u->phone, 'type' => 'mobile', 'primary' => true]] : [],
            'emails' => [['value' => (string)$u->email, 'primary' => true]], 'active' => $active,
            'roles' => [['value' => $role, 'primary' => true]],
            'meta' => ['resourceType' => 'User', 'created' => (string)($u->created_at ?? ''), 'lastModified' => (string)($u->updated_at ?? '')],
        ];
    }

    public function listUsers(Request $request): JsonResponse
    {
        $dir = $this->directory($request);
        $q = $this->managed($dir);
        if (preg_match('/userName\s+eq\s+"([^"]+)"/i', (string)$request->query('filter', ''), $m)) { $q->where('email', 'like', $m[1]); }
        $start = max(1, (int)$request->query('startIndex', 1)); $count = min(200, max(1, (int)$request->query('count', 100)));
        $total = (clone $q)->count();
        $rows = $q->orderBy('id')->forPage($start, $count)->get();
        return response()->json(['schemas' => [self::SCHEMA_LIST], 'totalResults' => $total, 'startIndex' => $start, 'itemsPerPage' => $count,
            'Resources' => $rows->map(fn($u) => $this->userResource($u, $dir))->values()->all()]);
    }

    public function createUser(Request $request): JsonResponse
    {
        $dir = $this->directory($request); $tenant = (int)($dir->tenant ?? 0);
        $d = $request->validate(['userName' => 'required|email|max:190', 'name.givenName' => 'nullable|string|max:120', 'name.familyName' => 'nullable|string|max:120',
            'displayName' => 'nullable|string|max:160', 'phoneNumbers' => 'nullable|array', 'phoneNumbers.*.value' => 'nullable|string|max:32', 'active' => 'nullable|boolean',
            'password' => 'nullable|string|max:200', 'roles' => 'nullable|array', 'roles.*.value' => 'nullable|string|max:40']);
        abort_if(DB::table('users')->where('email', $d['userName'])->exists(), 409, 'A user with this e-mail already exists.');
        // validate() nests dot-rule keys ('name.givenName' arrives as $d['name']['givenName']); data_get reads either shape.
        $name = trim((string)data_get($d, 'name.givenName', '') . ' ' . (string)data_get($d, 'name.familyName', '')) ?: ($d['displayName'] ?? '') ?: $d['userName'];
        $phone = $d['phoneNumbers'][0]['value'] ?? null;
        $role = $tenant > 0 ? 'manager' : 'admin';
        $requested = strtolower((string)($d['roles'][0]['value'] ?? ''));
        if ($tenant > 0 && in_array($requested, ['owner', 'manager', 'operator', 'agent'], true)) { $role = $requested; }
        $id = DB::transaction(static function () use ($d, $name, $phone, $role, $tenant) {
            $id = DB::table('users')->insertGetId(['name' => mb_substr($name, 0, 160), 'email' => $d['userName'], 'phone' => $phone, 'role' => $tenant > 0 ? 'reseller' : 'admin',
                'password' => Hash::make((string)($d['password'] ?? Str::random(32))), 'created_at' => now(), 'updated_at' => now()]);
            if ($tenant > 0 && ($d['active'] ?? true)) { DB::table('reseller_members')->insert(['reseller_id' => $tenant, 'user_id' => $id, 'role' => $role, 'created_at' => now(), 'updated_at' => now()]); }
            return $id;
        });
        AuditHashChain::record(['reseller_id' => $tenant ?: null, 'actor_id' => null, 'event' => 'scim.user_created', 'subject_type' => 'user', 'subject_id' => (string)$id, 'metadata' => json_encode(['directory_id' => (int)$dir->id, 'email' => $d['userName'], 'member_role' => $tenant > 0 ? $role : null])]);
        DB::table('scim_directories')->where('id', $dir->id)->update(['last_sync_at' => now(), 'updated_at' => now()]);
        $u = DB::table('users')->where('id', $id)->first();
        return response()->json($this->userResource($u, $dir) + ['meta' => ['resourceType' => 'User', 'location' => url('/api/scim/v2/Users/'.$id)]], 201);
    }

    public function getUser(Request $request, string $id): JsonResponse
    {
        $dir = $this->directory($request);
        $u = $this->managed($dir)->where('id', (int)$id)->first();
        abort_unless($u, 404, 'User not found.');
        return response()->json($this->userResource($u, $dir));
    }

    /** PATCH: replace/add/remove of active, name parts, phone and the member role (SCIM PatchOp). */
    public function patchUser(Request $request, string $id): JsonResponse
    {
        $dir = $this->directory($request); $tenant = (int)($dir->tenant ?? 0);
        $u = $this->managed($dir)->where('id', (int)$id)->first(); abort_unless($u, 404, 'User not found.');
        $ops = $request->validate(['schemas' => 'nullable|array', 'Operations' => 'required|array', 'Operations.*.op' => 'required|string|in:add,replace,remove', 'Operations.*.path' => 'nullable|string|max:60', 'Operations.*.value' => 'nullable']);
        $patch = ['updated_at' => now()]; $given = null; $family = null; $memberRole = null; $active = null; $paths = [];
        foreach ($ops['Operations'] as $op) {
            $value = $op['value'] ?? null;
            $items = ((string)($op['path'] ?? '') === '' && is_array($value)) ? $value : [(string)($op['path'] ?? '') => $value];   // path-less bulk value map or one path
            foreach ($items as $path => $val) {
                $paths[] = (string)$path;
                switch ((string)$path) {
                    case 'active': $active = filter_var($val, FILTER_VALIDATE_BOOLEAN); break;
                    case 'name.givenName': $given = (string)$val; break;
                    case 'name.familyName': $family = (string)$val; break;
                    case 'name.formatted': case 'displayName': $patch['name'] = mb_substr((string)$val, 0, 160); break;
                    case 'phoneNumbers': case 'phoneNumbers[0].value': case 'phoneNumbers.value': $patch['phone'] = is_array($val) ? ($val[0]['value'] ?? null) : (string)$val; break;
                    case 'roles': case 'roles[0].value': case 'roles.value':
                        $role = strtolower((string)(is_array($val) ? ($val[0]['value'] ?? '') : $val));
                        if (in_array($role, ['owner', 'manager', 'operator', 'agent'], true)) { $memberRole = $role; }
                        break;
                    default: break;
                }
            }
        }
        if ($given !== null || $family !== null) {
            $parts = preg_split('/\s+/', trim((string)$u->name)) ?: [];
            $patch['name'] = trim(($given ?? ($parts[0] ?? '')).' '.($family ?? implode(' ', array_slice($parts, 1))));
        }
        DB::table('users')->where('id', $u->id)->update(array_filter($patch, static fn($v, $k) => $v !== null || $k === 'updated_at', ARRAY_FILTER_USE_BOTH));
        $recordedRole = null;   // role written to the audit row so a later reactivation can restore it
        if ($tenant > 0) {
            $current = (string)DB::table('reseller_members')->where('reseller_id', $tenant)->where('user_id', $u->id)->value('role');
            if ($active === false) {
                DB::table('reseller_members')->where('reseller_id', $tenant)->where('user_id', $u->id)->delete();
                $recordedRole = $current !== '' ? $current : null;
            } elseif ($active === true) {
                // Reactivation keeps the role the user had (explicit role op > last recorded > current > manager).
                $role = $memberRole ?? $this->lastMemberRole($dir, (int)$u->id) ?? ($current !== '' ? $current : 'manager');
                DB::table('reseller_members')->updateOrInsert(['reseller_id' => $tenant, 'user_id' => $u->id], ['role' => $role, 'updated_at' => now(), 'created_at' => now()]);
                $recordedRole = $role;
            } elseif ($memberRole !== null) {
                DB::table('reseller_members')->where('reseller_id', $tenant)->where('user_id', $u->id)->update(['role' => $memberRole, 'updated_at' => now()]);
                $recordedRole = $memberRole;
            }
        }
        AuditHashChain::record(['reseller_id' => $tenant ?: null, 'actor_id' => null, 'event' => 'scim.user_patched', 'subject_type' => 'user', 'subject_id' => (string)$u->id, 'metadata' => json_encode(['directory_id' => (int)$dir->id, 'paths' => $paths, 'member_role' => $recordedRole])]);
        DB::table('scim_directories')->where('id', $dir->id)->update(['last_sync_at' => now(), 'updated_at' => now()]);
        return response()->json($this->userResource(DB::table('users')->where('id', $u->id)->first(), $dir));
    }

    /** DELETE deactivates: the user loses the reseller membership (platform directories keep their admins). */
    public function deactivateUser(Request $request, string $id): JsonResponse
    {
        $dir = $this->directory($request); $tenant = (int)($dir->tenant ?? 0);
        // A directory-managed user stays visible (active=false) after deactivation, so DELETE is idempotent here.
        $u = $this->managed($dir)->where('id', (int)$id)->first(); abort_unless($u, 404, 'User not found.');
        $removed = null;
        if ($tenant > 0) { $removed = DB::table('reseller_members')->where('reseller_id', $tenant)->where('user_id', $u->id)->value('role'); DB::table('reseller_members')->where('reseller_id', $tenant)->where('user_id', $u->id)->delete(); }
        AuditHashChain::record(['reseller_id' => $tenant ?: null, 'actor_id' => null, 'event' => 'scim.user_deactivated', 'subject_type' => 'user', 'subject_id' => (string)$u->id, 'metadata' => json_encode(['directory_id' => (int)$dir->id, 'member_role' => $removed])]);
        return response()->json(null, 204);
    }

    private function groupResource(object $dir): array
    {
        $tenant = (int)($dir->tenant ?? 0);
        $r = $tenant > 0 ? DB::table('resellers')->where('id', $tenant)->first() : null;
        return ['schemas' => [self::SCHEMA_GROUP], 'id' => (string)$tenant, 'displayName' => (string)($r->name ?? 'Platform administrators'),
            'members' => $this->scope($dir)->orderBy('id')->get(['id', 'name', 'email'])->map(static fn($u) => ['value' => (string)$u->id, 'display' => (string)$u->name, '$ref' => url('/api/scim/v2/Users/'.$u->id)])->all(),
            'meta' => ['resourceType' => 'Group']];
    }

    public function listGroups(Request $request): JsonResponse
    {
        $dir = $this->directory($request); $g = $this->groupResource($dir);
        return response()->json(['schemas' => [self::SCHEMA_LIST], 'totalResults' => 1, 'startIndex' => 1, 'itemsPerPage' => 1, 'Resources' => [$g]]);
    }

    public function getGroup(Request $request, string $id): JsonResponse
    {
        $dir = $this->directory($request); abort_unless((int)$id === (int)($dir->tenant ?? 0), 404, 'Group not found.');
        return response()->json($this->groupResource($dir));
    }

    /** Group membership changes: add members (user ids or user objects) / remove members. */
    public function patchGroup(Request $request, string $id): JsonResponse
    {
        $dir = $this->directory($request); $tenant = (int)($dir->tenant ?? 0);
        abort_unless($tenant > 0 && (int)$id === $tenant, 404, 'Group not found.');
        $ops = $request->validate(['Operations' => 'required|array', 'Operations.*.op' => 'required|string|in:add,remove', 'Operations.*.path' => 'nullable|string|max:60', 'Operations.*.value' => 'nullable']);
        foreach ($ops['Operations'] as $op) {
            $members = (array)($op['value'] ?? []);
            foreach ($members as $m) { $uid = (int)(is_array($m) ? ($m['value'] ?? 0) : $m); if ($uid <= 0) { continue; }
                if ($op['op'] === 'add') { DB::table('reseller_members')->updateOrInsert(['reseller_id' => $tenant, 'user_id' => $uid], ['role' => 'manager', 'updated_at' => now(), 'created_at' => now()]); }
                else { DB::table('reseller_members')->where('reseller_id', $tenant)->where('user_id', $uid)->delete(); } }
        }
        AuditHashChain::record(['reseller_id' => $tenant, 'actor_id' => null, 'event' => 'scim.group_patched', 'subject_type' => 'reseller', 'subject_id' => (string)$tenant, 'metadata' => json_encode(['directory_id' => (int)$dir->id])]);
        return response()->json($this->groupResource($dir));
    }

    public function resourceTypes(): JsonResponse
    {
        return response()->json(['schemas' => ['urn:ietf:params:scim:schemas:core:2.0:ResourceType'], 'totalResults' => 2, 'Resources' => [
            ['id' => 'User', 'name' => 'User', 'endpoint' => '/Users', 'schema' => self::SCHEMA_USER], ['id' => 'Group', 'name' => 'Group', 'endpoint' => '/Groups', 'schema' => self::SCHEMA_GROUP]]]);
    }

    public function schemas(): JsonResponse
    {
        return response()->json(['schemas' => ['urn:ietf:params:scim:schemas:core:2.0:Schema'], 'Resources' => [
            ['id' => self::SCHEMA_USER, 'name' => 'User', 'attributes' => [['name' => 'userName', 'type' => 'string', 'required' => true, 'uniqueness' => 'global'], ['name' => 'name', 'type' => 'complex'], ['name' => 'displayName', 'type' => 'string'], ['name' => 'phoneNumbers', 'type' => 'complex', 'multiValued' => true], ['name' => 'active', 'type' => 'boolean'], ['name' => 'roles', 'type' => 'complex', 'multiValued' => true]]],
            ['id' => self::SCHEMA_GROUP, 'name' => 'Group', 'attributes' => [['name' => 'displayName', 'type' => 'string'], ['name' => 'members', 'type' => 'complex', 'multiValued' => true]]]]]);
    }

    public function serviceProviderConfig(): JsonResponse
    {
        return response()->json(['schemas' => ['urn:ietf:params:scim:schemas:core:2.0:ServiceProviderConfig'], 'patch' => ['supported' => true], 'bulk' => ['supported' => false], 'filter' => ['supported' => true, 'maxResults' => 200], 'changePassword' => ['supported' => false], 'sort' => ['supported' => false], 'authenticationSchemes' => [['type' => 'oauthbearertoken', 'name' => 'OAuth Bearer Token', 'description' => 'Authentication scheme using the OAuth Bearer Token standard', 'primary' => true]]]);
    }
}
