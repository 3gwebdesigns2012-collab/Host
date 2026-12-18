<?php

namespace App\Http\Controllers;

use App\Models\Currency;
use App\Models\Tenant;
use App\Services\AvatarUploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Account identity, security, preferences and privacy actions for the IT services portal. */
class AccountController extends Controller
{
    public function profile(Request $request): View
    {
        return view('account.profile', [
            'user' => $request->user(),
            'counties' => config('kenya.counties', []),
            'currencies' => $this->supportedCurrencyCodes(),
        ]);
    }

    public function updateProfile(Request $request, AvatarUploadService $avatars): RedirectResponse
    {
        if ($phpErr = AvatarUploadService::rawPhpUploadError('avatar')) {
            return back()->withErrors(['avatar' => $phpErr])->withInput();
        }

        $user = $request->user();
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'nullable|email|max:191|unique:users,email,'.$user->id,
            'phone' => 'nullable|string|max:32',
            'whatsapp_number' => 'nullable|string|max:32',
            'county' => 'nullable|string|max:80',
            'town' => 'nullable|string|max:120',
            'address' => 'nullable|string|max:255',
            'bio' => 'nullable|string|max:2000',
            'preferred_currency' => ['nullable', 'string', Rule::in($this->supportedCurrencyCodes())],
            'preferred_locale' => 'nullable|in:en,sw',
            'avatar' => 'nullable|file|max:15360',
            'remove_avatar' => 'nullable|boolean',
        ]);

        if (empty($data['email'])) {
            unset($data['email']);
        } else {
            $data['email'] = strtolower($data['email']);
        }

        if ($request->hasFile('avatar')) {
            $file = $request->file('avatar');
            if (! AvatarUploadService::validateExtension($file)) {
                return back()->withErrors(['avatar' => 'Profile image must be JPG, JPEG, PNG, WEBP, or GIF.'])->withInput();
            }
            $data['avatar'] = $avatars->store($user, $file);
        } else {
            unset($data['avatar']);
            if ($request->boolean('remove_avatar')) {
                $avatars->deleteLocal($user->avatar);
                $data['avatar'] = null;
            }
        }
        unset($data['remove_avatar']);
        $user->update($data);

        return back()->with('success', 'Account profile saved successfully.');
    }

    /** Currency choices must match the configured active tenant/global catalog. */
    private function supportedCurrencyCodes(): array
    {
        $codes = ['USD'];
        try {
            $activeTenant = function_exists('tenant') ? tenant() : null;
            if ($activeTenant instanceof Tenant) {
                $codes[] = strtoupper((string) $activeTenant->default_currency);
                $codes = array_merge($codes, $activeTenant->cachedCurrencies()
                    ->pluck('currency_code')->map(static fn ($code) => strtoupper((string) $code))->all());
            }
            $codes = array_merge($codes, Currency::query()->where('is_active', true)->pluck('code')
                ->map(static fn ($code) => strtoupper((string) $code))->all());
        } catch (\Throwable) {
            // Keep USD available when regional currency tables are not installed yet.
        }

        return array_values(array_unique(array_filter($codes, static fn ($code) => preg_match('/^[A-Z]{3}$/', $code) === 1)));
    }

    public function security(Request $request): View
    {
        return view('account.security', ['user' => $request->user()]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);
        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => 'Current password does not match.']);
        }
        $user->update(['password' => Hash::make($data['password'])]);

        return back()->with('success', 'Password updated successfully.');
    }

    public function updateNotifications(Request $request): RedirectResponse
    {
        $prefs = array_merge((array) ($request->user()->preferences ?? []), [
            'sms_alerts' => $request->boolean('sms_alerts'),
            'weekly_digest' => $request->boolean('weekly_digest'),
            'push_enabled' => $request->boolean('push_enabled'),
        ]);
        $request->user()->update([
            'email_alerts' => $request->boolean('email_alerts'),
            'preferences' => $prefs,
        ]);

        return back()->with('success', 'Notification preferences saved.');
    }

    public function exportData(Request $request): StreamedResponse
    {
        $user = $request->user();
        $userId = (int) $user->id;

        return response()->streamDownload(static function () use ($user, $userId): void {
            $export = [
                'exported_at' => now()->toIso8601String(),
                'platform' => 'Remitova IT services',
                'profile' => $user->only(['name', 'email', 'phone', 'country', 'county', 'town', 'role', 'preferred_currency', 'created_at']),
                'preferences' => [
                    'email_alerts' => $user->email_alerts,
                    'settings' => $user->preferences,
                ],
            ];

            foreach (['remitova_orders', 'remitova_service_instances', 'remitova_invoices', 'remitova_tickets', 'remitova_project_briefs'] as $table) {
                if (DB::getSchemaBuilder()->hasTable($table)) {
                    $export[$table] = DB::table($table)->where('user_id', $userId)->get()->toArray();
                }
            }

            echo json_encode($export, JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE);
        }, 'remitova-account-data.json', ['Content-Type' => 'application/json; charset=UTF-8']);
    }

    public function deleteAccount(Request $request): View
    {
        return view('account.delete', ['user' => $request->user()]);
    }

    public function destroyAccount(Request $request): RedirectResponse
    {
        $request->validate(['password' => 'required|string']);
        $user = $request->user();
        if (! Hash::check($request->password, $user->password)) {
            return back()->withErrors(['password' => 'Incorrect password.']);
        }
        Auth::logout();
        $user->delete();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('info', 'Your account has been deleted.');
    }
}
