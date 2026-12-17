<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\NotificationPreference;
use App\Models\UserNotification;
use App\Services\PasswordPolicyService;
use App\Services\TotpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * Parts 31 & 32: User TOTP 2FA setup/backup codes, Password Policy/History updates,
 * and In-App Notification Center with channel/event preferences & quiet hours.
 */
class AccountSecurityNotificationController extends Controller
{
    /* ===================== PART 31: TOTP 2FA & PASSWORD POLICY ===================== */
    public function show2fa(Request $request, TotpService $totp): View
    {
        $user = $request->user();
        $pendingSecret = session('kad_2fa_pending_secret');
        if (! $user->two_factor_enabled && ! $pendingSecret) {
            $pendingSecret = $totp->generateSecret();
            session()->put('kad_2fa_pending_secret', $pendingSecret);
        }

        $issuer = (string) config('app.name', 'Remitova');
        $qrUri = $pendingSecret ? $totp->qrDataUri($issuer, $user->email, $pendingSecret, 190) : null;
        $remainingBackup = is_array($arr = json_decode((string) $user->two_factor_backup_codes, true)) ? count($arr) : 0;

        return view('account.security-2fa', compact('user', 'pendingSecret', 'qrUri', 'remainingBackup'));
    }

    public function enable2fa(Request $request, TotpService $totp): RedirectResponse
    {
        $data = $request->validate([
            'code' => 'required|string|max:12',
            'recovery_channel' => 'nullable|in:email,sms',
        ]);

        $secret = (string) session('kad_2fa_pending_secret', '');
        if ($secret === '' || ! $totp->verifyCode($secret, $data['code'])) {
            return back()->withErrors(['code' => 'Invalid 6-digit authenticator code. Please check your device time and try again.']);
        }

        $codes = $totp->generateBackupCodes(10);
        $user = $request->user();
        $user->forceFill([
            'two_factor_enabled' => true,
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_backup_codes' => json_encode($codes['hashed']),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_channel' => ($data['recovery_channel'] ?? '') ?: 'email',
        ])->save();

        session()->forget('kad_2fa_pending_secret');

        UserNotification::sendTo(
            $user->id,
            'security',
            'Two-Factor Authentication Enabled',
            'Authenticator TOTP 2FA is now protecting your account. Store your 10 recovery backup codes safely.',
            route('account.security.2fa'),
            '🔐',
            'success'
        );

        return back()
            ->with('success', 'Two-Factor Authentication enabled! Save these 10 single-use backup codes immediately.')
            ->with('new_backup_codes', $codes['plain']);
    }

    public function regenerateBackupCodes(Request $request, TotpService $totp): RedirectResponse
    {
        $user = $request->user();
        if (! $user->two_factor_enabled) {
            return back()->with('error', 'Enable 2FA first before generating backup codes.');
        }

        $codes = $totp->generateBackupCodes(10);
        $user->forceFill(['two_factor_backup_codes' => json_encode($codes['hashed'])])->save();

        return back()
            ->with('success', 'Generated 10 fresh backup codes (previous codes invalidated).')
            ->with('new_backup_codes', $codes['plain']);
    }

    public function disable2fa(Request $request): RedirectResponse
    {
        $data = $request->validate(['current_password' => 'required|string']);
        $user = $request->user();

        if (! Hash::check($data['current_password'], (string) $user->password)) {
            return back()->withErrors(['current_password' => 'Current password does not match.']);
        }

        $user->forceFill([
            'two_factor_enabled' => false,
            'two_factor_secret' => null,
            'two_factor_backup_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        UserNotification::sendTo(
            $user->id,
            'security',
            'Two-Factor Authentication Disabled',
            'TOTP 2FA was turned off on your account. Re-enable anytime if this was unintentional.',
            route('account.security.2fa'),
            '⚠️',
            'warning'
        );

        return back()->with('success', 'Two-Factor Authentication has been disabled.');
    }

    public function updatePassword(Request $request, PasswordPolicyService $policy): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|confirmed',
        ]);

        $user = $request->user();
        if (! Hash::check($data['current_password'], (string) $user->password)) {
            return back()->withErrors(['current_password' => 'Current password is incorrect.']);
        }

        $errs = $policy->validate($data['password'], $user);
        if ($errs !== []) {
            return back()->withErrors(['password' => implode(' ', $errs)]);
        }

        // Record previous hash so last-N history blocks immediate reuse
        $policy->recordPasswordHash($user, (string) $user->password);
        $newHash = Hash::make($data['password']);
        $user->forceFill(['password' => $newHash])->save();
        $policy->recordPasswordHash($user, $newHash);

        UserNotification::sendTo($user->id, 'security', 'Password Changed', 'Your account password was updated successfully.', route('account.security.2fa'), '🔑', 'info');

        return back()->with('success', 'Password updated successfully.');
    }

    /* ===================== PART 32: IN-APP NOTIFICATION CENTER ===================== */
    public function notifications(Request $request): View
    {
        $user = $request->user();
        $category = (string) $request->query('category', '');
        if ($category === 'import') $category = 'project_delivery';
        $q = UserNotification::query()->where('user_id', $user->id)->latest();
        if ($category === 'project_delivery') {
            $q->whereIn('category', ['project_delivery', 'import']);
        } elseif ($category !== '') {
            $q->where('category', $category);
        }
        $items = $q->paginate(20)->withQueryString();
        $unreadCount = UserNotification::query()->where('user_id', $user->id)->whereNull('read_at')->count();
        $pref = NotificationPreference::forUser($user->id);

        return view('account.notifications', compact('items', 'unreadCount', 'pref', 'category'));
    }

    public function unreadSummary(Request $request): JsonResponse
    {
        $uid = $request->user()->id;
        $count = UserNotification::query()->where('user_id', $uid)->whereNull('read_at')->count();
        $recent = UserNotification::query()->where('user_id', $uid)->latest()->limit(6)->get([
            'id', 'category', 'title', 'body', 'action_url', 'icon', 'level', 'read_at', 'created_at',
        ]);

        return response()->json(['unread' => $count, 'items' => $recent]);
    }

    public function markRead(Request $request, UserNotification $notification): RedirectResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 403);
        if (! $notification->read_at) {
            $notification->update(['read_at' => now()]);
        }

        return $notification->action_url ? redirect($notification->action_url) : back();
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        UserNotification::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back()->with('success', 'All notifications marked as read.');
    }

    public function saveNotificationPreferences(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'quiet_start' => 'required|regex:/^\d{2}:\d{2}$/',
            'quiet_end' => 'required|regex:/^\d{2}:\d{2}$/',
        ]);

        $events = [];
        foreach (array_keys(NotificationPreference::DEFAULT_EVENTS) as $ev) {
            $events[$ev] = $ev === 'security' ? true : $request->boolean("events.{$ev}");
        }

        $pref = NotificationPreference::forUser($request->user()->id);
        $pref->update([
            'channel_in_app' => $request->boolean('channel_in_app'),
            'channel_email' => $request->boolean('channel_email'),
            'channel_sms' => $request->boolean('channel_sms'),
            'channel_whatsapp' => $request->boolean('channel_whatsapp'),
            'events_json' => $events,
            'quiet_hours_enabled' => $request->boolean('quiet_hours_enabled'),
            'quiet_start' => $data['quiet_start'],
            'quiet_end' => $data['quiet_end'],
        ]);

        return back()->with('success', 'Notification channels, events & quiet hours saved.');
    }
}
