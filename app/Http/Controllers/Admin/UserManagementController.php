<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SmsLog;
use App\Models\User;
use App\Services\AvatarUploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Full Admin User & Organization Profile Management:
 * View profile, edit ALL details, activate, suspend (with reason), ban, unban,
 * verify KYC, manually verify account OTP, impersonate (audit logged), and delete.
 */
class UserManagementController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $role = $request->query('role');
        $status = $request->query('status');
        $onlineOnly = $request->boolean('online');
        $onlineSince = now()->subMinutes(5);

        $users = User::query()
            ->forCurrentTenant()
            ->when($q !== '', static function ($query) use ($q): void {
                $query->where(static fn ($x) => $x->where('name', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%")
                    ->orWhere('organization_name', 'like', "%{$q}%")
                    ->orWhere('kra_pin', 'like', "%{$q}%"));
            })
            ->when($role, static fn ($query) => $query->where('role', $role))
            ->when($status, static fn ($query) => $query->where('status', $status))
            ->when($onlineOnly, static fn ($query) => $query->where('last_seen_at', '>=', $onlineSince))
            ->when($onlineOnly, static fn ($query) => $query->orderByDesc('last_seen_at'), static fn ($query) => $query->latest('id'))
            ->paginate(20)->withQueryString();

        $onlineCount = User::query()->where('last_seen_at', '>=', $onlineSince)->count();

        return view('admin.users.index', compact('users', 'q', 'role', 'status', 'onlineOnly', 'onlineCount'));
    }

    public function online(Request $request): View
    {
        $windowMinutes = max(1, min(1440, (int) $request->query('minutes', 5)));
        $since = now()->subMinutes($windowMinutes);

        $onlineUsers = User::query()
            ->where('last_seen_at', '>=', $since)
            ->orderByDesc('last_seen_at')
            ->paginate(30)
            ->withQueryString();

        $recentLogins = User::query()
            ->whereNotNull('last_login_at')
            ->orderByDesc('last_login_at')
            ->limit(20)
            ->get();

        $byRole = User::query()
            ->where('last_seen_at', '>=', $since)
            ->selectRaw('role, COUNT(*) as cnt')
            ->groupBy('role')
            ->pluck('cnt', 'role')
            ->all();

        return view('admin.users.online', compact('onlineUsers', 'recentLogins', 'windowMinutes', 'byRole'));
    }

    public function show(int $id): View
    {
        $user = User::with(['payments' => static fn ($q) => $q->latest('id')->limit(10), 'agents'])
            ->findOrFail($id);

        $remitovaOrders = collect();
        $remitovaOrdersCount = 0;
        if (Schema::hasTable('remitova_orders')) {
            $remitovaOrdersCount = DB::table('remitova_orders')->where('user_id', $user->id)->count();
            $remitovaOrders = DB::table('remitova_orders as remitova_order')
                ->leftJoin('services', 'services.id', '=', 'remitova_order.service_id')
                ->leftJoin('service_packages', 'service_packages.id', '=', 'remitova_order.package_id')
                ->where('remitova_order.user_id', $user->id)
                ->orderByDesc('remitova_order.id')->limit(12)
                ->get([
                    'remitova_order.number', 'remitova_order.status', 'remitova_order.total',
                    'remitova_order.currency', 'remitova_order.created_at',
                    DB::raw('COALESCE(services.name, service_packages.name) as service_name'),
                ]);
        }

        $smsLogs = SmsLog::query()
            ->where(static fn ($q) => $q->where('user_id', $user->id)->orWhere('recipient_phone', 'like', '%'.substr(preg_replace('/\D+/', '', (string) $user->phone), -9).'%'))
            ->latest('id')->limit(10)->get();

        $counties = config('kenya.counties', []);

        return view('admin.users.show', compact('user', 'smsLogs', 'counties', 'remitovaOrders', 'remitovaOrdersCount'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $user = User::query()->forCurrentTenant()->findOrFail($id);
        $actor = $request->user();

        if ($actor && $actor->isSupportStaff() && $user->isFullAdmin()) {
            abort(403, 'Support Staff cannot modify Administrator accounts.');
        }

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:191|unique:users,email,'.$user->id,
            'phone' => 'nullable|string|max:32',
            'whatsapp_number' => 'nullable|string|max:32',
            'role' => 'required|in:admin,super_admin,moderator,support,support_staff,analyst,organization,dealer,agent,sales_agent,technical_specialist,mechanic,technology_assessor,valuer,solutions_partner,insurance_agent,consultant,user',
            'status' => 'required|in:active,suspended,banned,pending',
            'suspension_reason' => 'nullable|string|max:500',
            'organization_name' => 'nullable|string|max:160',
            'slug' => 'nullable|string|max:160|unique:users,slug,'.$user->id,
            'business_reg_no' => 'nullable|string|max:64',
            'kra_pin' => 'nullable|string|max:32',
            'national_id_masked' => 'nullable|string|max:32',
            'kyc_status' => 'required|in:unverified,pending,verified,rejected',
            'county' => 'nullable|string|max:80',
            'town' => 'nullable|string|max:120',
            'address' => 'nullable|string|max:255',
            'bio' => 'nullable|string|max:2000',
            'wallet_balance' => 'nullable|numeric|min:0',
            'new_password' => 'nullable|string|min:8',
        ]);
        $data['role'] = match ($data['role']) {
            'dealer' => 'organization',
            'mechanic' => 'technical_specialist',
            'valuer' => 'technology_assessor',
            'insurance_agent' => 'solutions_partner',
            default => $data['role'],
        };

        if ($actor && $actor->isSupportStaff()) {
            if (in_array($data['role'], ['admin', 'super_admin', 'moderator', 'analyst'], true) && $data['role'] !== $user->role) {
                abort(403, 'Support Staff cannot promote users to Administrator roles.');
            }
            // Support Staff cannot alter financial wallet balances
            unset($data['wallet_balance']);
        }

        $old = $user->only(['role', 'status', 'kyc_status', 'is_verified', 'is_banned']);

        $payload = [
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'phone' => $data['phone'] ?? null,
            'whatsapp_number' => $data['whatsapp_number'] ?? null,
            'role' => $data['role'],
            'status' => $data['status'],
            'is_banned' => $data['status'] === 'banned',
            'suspended_at' => $data['status'] === 'suspended' ? ($user->suspended_at ?? now()) : null,
            'suspension_reason' => in_array($data['status'], ['suspended', 'banned'], true) ? ($data['suspension_reason'] ?? null) : null,
            'organization_name' => $data['organization_name'] ?? null,
            'slug' => ! empty($data['slug']) ? Str::slug($data['slug']) : $user->slug,
            'business_reg_no' => $data['business_reg_no'] ?? null,
            'kra_pin' => ! empty($data['kra_pin']) ? strtoupper($data['kra_pin']) : null,
            'national_id_masked' => $data['national_id_masked'] ?? null,
            'kyc_status' => $data['kyc_status'],
            'is_verified' => $data['kyc_status'] === 'verified' || $request->boolean('is_verified'),
            'county' => ($data['county'] ?? '') ?: 'Nairobi',
            'town' => $data['town'] ?? null,
            'address' => $data['address'] ?? null,
            'bio' => $data['bio'] ?? null,
            'wallet_balance' => $data['wallet_balance'] ?? $user->wallet_balance,
        ];

        if ($request->hasFile('avatar')) {
            $file = $request->file('avatar');
            if (AvatarUploadService::validateExtension($file)) {
                $payload['avatar'] = app(AvatarUploadService::class)->store($user, $file);
            }
        }

        if (! empty($data['new_password'])) {
            $payload['password'] = Hash::make($data['new_password']);
        }
        if ($request->boolean('mark_account_verified') && ! $user->account_verified_at) {
            $payload['email_verified_at'] = now();
            $payload['phone_verified_at'] = $user->phone ? now() : null;
            $payload['account_verified_at'] = now();
            $payload['verification_channel'] = 'admin';
        }

        $user->update($payload);
        AuditLog::record('user.updated', "Admin updated full profile for {$user->email}", $user, $old, $user->only(['role', 'status', 'kyc_status', 'is_verified', 'is_banned']));

        return back()->with('success', "User profile for {$user->name} updated successfully.");
    }

    public function activate(int $id): RedirectResponse
    {
        $user = User::query()->forCurrentTenant()->findOrFail($id);
        if (auth()->user()?->isSupportStaff() && $user->isFullAdmin()) {
            abort(403, 'Support Staff cannot modify Administrator accounts.');
        }
        $user->update(['status' => 'active', 'is_banned' => false, 'suspended_at' => null, 'suspension_reason' => null]);
        AuditLog::record('user.activated', "Activated account {$user->email}", $user);

        return back()->with('success', "{$user->name} activated.");
    }

    public function suspend(Request $request, int $id): RedirectResponse
    {
        $user = User::query()->forCurrentTenant()->findOrFail($id);
        if ($request->user()?->isSupportStaff() && $user->isFullAdmin()) {
            abort(403, 'Support Staff cannot suspend Administrator accounts.');
        }
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot suspend your own active admin account.');
        }
        $reason = strip_tags((string) $request->input('reason', 'Suspended by administrator pending review.'));
        $user->update(['status' => 'suspended', 'suspended_at' => now(), 'suspension_reason' => $reason]);
        AuditLog::record('user.suspended', "Suspended {$user->email}: {$reason}", $user);

        return back()->with('warning', "{$user->name} has been suspended.");
    }

    public function ban(Request $request, int $id): RedirectResponse
    {
        $user = User::query()->forCurrentTenant()->findOrFail($id);
        if ($request->user()?->isSupportStaff() && $user->isFullAdmin()) {
            abort(403, 'Support Staff cannot ban Administrator accounts.');
        }
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot ban your own account.');
        }
        $reason = strip_tags((string) $request->input('reason', 'Account banned for policy violation.'));
        $user->update(['status' => 'banned', 'is_banned' => true, 'suspension_reason' => $reason]);
        AuditLog::record('user.banned', "Banned {$user->email}: {$reason}", $user);

        return back()->with('warning', "{$user->name} has been banned.");
    }

    public function verifyAccount(int $id): RedirectResponse
    {
        $user = User::query()->findOrFail($id);
        $now = now();
        $user->update([
            'email_verified_at' => $user->email_verified_at ?? $now,
            'phone_verified_at' => $user->phone ? ($user->phone_verified_at ?? $now) : null,
            'account_verified_at' => $now,
            'verification_channel' => 'admin',
            'is_verified' => true,
            'kyc_status' => $user->isOrganization() ? 'verified' : $user->kyc_status,
        ]);
        AuditLog::record('user.verified_by_admin', "Verified user/KYC for {$user->email}", $user);

        return back()->with('success', "{$user->name} marked as verified.");
    }

    public function impersonate(Request $request, int $id): RedirectResponse
    {
        $target = User::query()->findOrFail($id);
        /** @var User $admin */
        $admin = $request->user();

        if ($target->id === $admin->id) {
            return back()->with('info', 'Already logged in as this user.');
        }

        if ($target->isAdmin()) {
            return back()->with('error', 'Security policy blocks impersonating another administrator or staff account.');
        }

        $requireReason = (bool) \App\Models\Setting::getValue('security.impersonation_require_reason', true);
        $data = $request->validate([
            'reason' => ($requireReason ? 'required' : 'nullable').'|string|min:5|max:300',
            'read_only' => 'nullable|boolean',
        ]);

        $reason = trim((string) (($data['reason'] ?? '') ?: 'Administrative support verification'));
        $defaultReadOnly = (bool) \App\Models\Setting::getValue('security.impersonation_default_readonly', true);
        $isReadOnly = $request->has('read_only') ? $request->boolean('read_only') : $defaultReadOnly;
        $timeoutMins = max(5, (int) \App\Models\Setting::getValue('security.impersonation_timeout_minutes', 30));
        $expiresAt = now()->addMinutes($timeoutMins);

        $log = \App\Models\ImpersonationLog::query()->create([
            'admin_id' => $admin->id,
            'target_user_id' => $target->id,
            'reason' => $reason,
            'is_read_only' => $isReadOnly,
            'ip_address' => $request->ip(),
            'user_agent' => \Illuminate\Support\Str::limit((string) $request->userAgent(), 250),
            'started_at' => now(),
            'expires_at' => $expiresAt,
        ]);

        $request->session()->put([
            'impersonator_admin_id' => $admin->id,
            'impersonation_log_id' => $log->id,
            'impersonation_expires_at' => $expiresAt->toIso8601String(),
            'impersonation_read_only' => $isReadOnly,
            'impersonation_reason' => $reason,
        ]);

        AuditLog::record(
            'admin.impersonate_start',
            "Admin {$admin->email} impersonating {$target->email} (".($isReadOnly ? 'READ-ONLY' : 'STANDARD').", {$timeoutMins}m) — Reason: {$reason}",
            $target
        );
        Auth::login($target);

        return redirect()->route($target->dashboardRouteName())
            ->with('warning', "Audited Impersonation active as {$target->name} (".($isReadOnly ? 'Read-Only' : 'Restricted Write').", expires in {$timeoutMins} min).");
    }

    public function stopImpersonating(Request $request): RedirectResponse
    {
        $adminId = $request->session()->pull('impersonator_admin_id');
        $logId = $request->session()->pull('impersonation_log_id');
        $request->session()->forget(['impersonation_expires_at', 'impersonation_read_only', 'impersonation_reason']);

        if ($logId) {
            \App\Models\ImpersonationLog::query()->whereKey($logId)->update([
                'ended_at' => now(),
                'ended_reason' => 'manual',
            ]);
        }

        if (! $adminId) {
            return redirect()->route('home');
        }
        $admin = User::query()->findOrFail($adminId);
        Auth::login($admin);
        AuditLog::record('admin.impersonate_stop', 'Returned to Super Admin session', $admin);

        return redirect()->route('admin.users.index')->with('success', 'Impersonation ended & logged. Returned to Super Admin.');
    }

    public function destroy(int $id): RedirectResponse
    {
        $user = User::query()->findOrFail($id);
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own active admin account.');
        }
        AuditLog::record('user.deleted', "Soft-deleted account {$user->email}", $user);
        $user->delete();

        return redirect()->route('admin.users.index')->with('success', 'User moved to trash (soft-deleted).');
    }
}
