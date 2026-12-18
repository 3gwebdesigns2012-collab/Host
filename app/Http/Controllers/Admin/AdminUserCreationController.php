<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUserCreation;
use App\Models\AdminUserCreationSetting;
use App\Models\AuditLog;
use App\Models\UserType;
use App\Services\AdminUserCreationService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminUserCreationController extends Controller
{
    public function __construct(
        private readonly AdminUserCreationService $service,
    ) {}

    public function hub(Request $request): View
    {
        $settings = $this->service->settings();
        $userTypes = Schema::hasTable('user_types')
            ? UserType::where('is_active', true)->orderBy('sort_order')->get()
            : collect();
        $counties = config('kenya.counties', ['Nairobi', 'Mombasa', 'Kisumu', 'Nakuru', 'Kiambu', 'Uasin Gishu', 'Machakos']);

        $statusFilter = trim((string) $request->query('status', ''));
        $typeFilter = trim((string) $request->query('type', ''));
        $q = trim((string) $request->query('q', ''));

        $creations = AdminUserCreation::with(['admin:id,name', 'user:id,name,email,role,status,last_login_at'])
            ->when($statusFilter !== '', fn ($qr) => $qr->where('status', $statusFilter))
            ->when($typeFilter !== '', fn ($qr) => $qr->where('user_type', $typeFilter))
            ->when($q !== '', fn ($qr) => $qr->where(function ($sub) use ($q) {
                $sub->where('email', 'like', "%{$q}%")
                    ->orWhere('full_name', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%");
            }))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $rate = $this->service->checkRateLimit(auth()->id(), 0);

        $stats = [
            'total' => AdminUserCreation::count(),
            'pending' => AdminUserCreation::where('status', 'pending')->count(),
            'active' => AdminUserCreation::where('status', 'active')->count(),
            'opened' => AdminUserCreation::whereNotNull('welcome_email_opened_at')->count(),
            'expired' => AdminUserCreation::where('status', 'expired')->count(),
        ];

        $bulkPreview = session('bulk_preview_rows');
        $lastCreatedCreds = session('last_created_credentials');

        return view('admin.users.create-hub', compact(
            'settings',
            'userTypes',
            'counties',
            'creations',
            'rate',
            'stats',
            'statusFilter',
            'typeFilter',
            'q',
            'bulkPreview',
            'lastCreatedCreds',
        ));
    }

    public function storeSingle(Request $request): RedirectResponse
    {
        $data = $request->validate([
            // `users` keeps a UNIQUE email index alongside SoftDeletes, and the plain
            // `unique:users,email` rule counts trashed rows, so a deleted account blocked
            // re-inviting its address even though createUser() purges the trashed row.
            // Ignore soft-deleted users here so that purge is actually reachable.
            'email' => [
                'required', 'email', 'max:160',
                Rule::unique('users', 'email')->whereNull('deleted_at'),
            ],
            'user_type' => ['required', 'string', 'max:48'],
            'full_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'county' => ['nullable', 'string', 'max:80'],
            'coupon_percent' => ['nullable', 'numeric', 'min:1', 'max:80'],
            'custom_password' => ['nullable', 'string', 'min:8', 'max:64'],
            'expiry_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'locale' => ['nullable', 'in:en,sw'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $rate = $this->service->checkRateLimit($request->user()?->id, 1);
        if (! $rate['allowed']) {
            return back()->withInput()->with('error', "Hourly admin user creation limit reached ({$rate['used']}/{$rate['limit']}).");
        }

        $data['otp_bypass'] = $request->boolean('otp_bypass', true);
        $data['force_password_change'] = $request->boolean('force_password_change', true);
        $data['send_welcome_email'] = $request->boolean('send_welcome_email', true);
        $data['send_welcome_sms'] = $request->boolean('send_welcome_sms', false);
        $data['send_welcome_whatsapp'] = $request->boolean('send_welcome_whatsapp', false);

        try {
            $result = $this->service->createUser($data, $request->user());
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->with('error', "A user account with email {$data['email']} already exists.");
        } catch (\Throwable $e) {
            Log::error('Admin single user creation failed', [
                'email' => $data['email'],
                'user_type' => $data['user_type'],
                'admin_id' => $request->user()?->id,
                'error' => $e->getMessage(),
            ]);

            return back()->withInput()->with('error', 'Could not create this user: '.$e->getMessage());
        }

        AuditLog::record(
            'admin.user_created',
            "Admin created pre-verified {$data['user_type']} account: {$result['user']->email}",
            $result['user']
        );

        return redirect()->route('admin.users.create-hub')
            ->with('success', "Created pre-verified account for {$result['user']->email} (OTP verified).")
            ->with('last_created_credentials', [
                'email' => $result['user']->email,
                'name' => $result['user']->name,
                'role' => $result['user']->role,
                'password' => $result['plain_password'],
                'agent_code' => $result['agent_profile']?->agent_code,
                'referral_code' => $result['agent_profile']?->referral_code,
                'coupon_code' => $result['agent_profile']?->coupon?->code,
            ]);
    }

    public function bulkPreview(Request $request): RedirectResponse
    {
        $request->validate([
            'csv_file' => ['nullable', 'file', 'mimes:csv,txt', 'max:2048'],
            'raw_emails' => ['nullable', 'string', 'max:100000'],
            'default_user_type' => ['required', 'string', 'max:48'],
            'default_county' => ['nullable', 'string', 'max:80'],
        ]);

        $raw = (string) $request->input('raw_emails', '');
        if ($request->hasFile('csv_file')) {
            $raw = file_get_contents($request->file('csv_file')->getRealPath()) ?: '';
        }

        if (trim($raw) === '') {
            return back()->with('error', 'Please upload a CSV file or paste email rows to preview.');
        }

        $rows = $this->service->parseBulkRows(
            $raw,
            (string) $request->input('default_user_type', 'individual-client'),
            $request->input('default_county') ?: null,
        );

        return redirect()->route('admin.users.create-hub', ['mode' => 'bulk'])
            ->with('bulk_preview_rows', $rows)
            ->with('bulk_raw_text', $raw)
            ->with('info', 'Preview generated: '.collect($rows)->where('valid', true)->count().' valid, '.collect($rows)->where('valid', false)->count().' skipped.');
    }

    public function storeBulk(Request $request): RedirectResponse
    {
        $request->validate([
            'csv_file' => ['nullable', 'file', 'mimes:csv,txt', 'max:2048'],
            'raw_emails' => ['nullable', 'string', 'max:100000'],
            'default_user_type' => ['required', 'string', 'max:48'],
            'default_county' => ['nullable', 'string', 'max:80'],
            'locale' => ['nullable', 'in:en,sw'],
        ]);

        $raw = (string) $request->input('raw_emails', '');
        if ($request->hasFile('csv_file')) {
            $raw = file_get_contents($request->file('csv_file')->getRealPath()) ?: '';
        }

        if (trim($raw) === '') {
            return back()->with('error', 'Provide a CSV file or pasted emails to run bulk creation.');
        }

        $rows = $this->service->parseBulkRows(
            $raw,
            (string) $request->input('default_user_type', 'individual-client'),
            $request->input('default_county') ?: null,
        );

        $valid = array_values(array_filter($rows, fn ($r) => $r['valid']));
        $skipped = count($rows) - count($valid);

        if ($valid === []) {
            return back()->with('error', 'No valid new emails found (all invalid, duplicated, or already exist).');
        }

        $rate = $this->service->checkRateLimit($request->user()?->id, count($valid));
        if (! $rate['allowed']) {
            return back()->with('error', "Rate limit exceeded: {$rate['remaining']} creation slot(s) left this hour out of {$rate['limit']}.");
        }

        $created = 0;
        $failed = 0;
        $failures = [];
        foreach ($valid as $row) {
            try {
                $this->service->createUser([
                    'email' => $row['email'],
                    'user_type' => $row['user_type'],
                    'full_name' => $row['full_name'],
                    'phone' => $row['phone'],
                    'county' => $row['county'],
                    'locale' => $request->input('locale', 'en'),
                    'otp_bypass' => $request->boolean('otp_bypass', true),
                    'force_password_change' => $request->boolean('force_password_change', true),
                    'send_welcome_email' => $request->boolean('send_welcome_email', true),
                    'send_welcome_sms' => $request->boolean('send_welcome_sms', false),
                    'send_welcome_whatsapp' => $request->boolean('send_welcome_whatsapp', false),
                ], $request->user());
                $created++;
            } catch (\Throwable $e) {
                $failed++;
                $failures[] = "{$row['email']}: {$e->getMessage()}";
                Log::warning('Admin bulk user creation row failed', [
                    'email' => $row['email'],
                    'user_type' => $row['user_type'],
                    'admin_id' => $request->user()?->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        AuditLog::record('admin.users_bulk_created', "Bulk admin user creation: {$created} created, {$skipped} skipped, {$failed} failed");

        $response = redirect()->route('admin.users.create-hub')
            ->with('success', "Bulk creation complete: {$created} pre-verified user(s) created, {$skipped} skipped, {$failed} failed.");

        if ($failures !== []) {
            $response->with('error', 'Failed rows — '.implode(' | ', array_slice($failures, 0, 5)).(count($failures) > 5 ? ' (+'.(count($failures) - 5).' more)' : ''));
        }

        return $response;
    }

    public function downloadCsvTemplate(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['email', 'user_type', 'full_name', 'phone', 'county']);
            fputcsv($out, ['client.nairobi@example.com', 'business-client', 'Nairobi Business Client', '254712345601', 'Nairobi']);
            fputcsv($out, ['partner.mombasa@example.com', 'services-referral-partner', 'Hassan Ali — Services Referral Partner', '254712345602', 'Mombasa']);
            fputcsv($out, ['specialist.kisumu@example.com', 'it-consultant', 'John Otieno — IT Consultant', '254712345603', 'Kisumu']);
            fclose($out);
        }, 'remitova-account-invitation-template.csv', ['Content-Type' => 'text/csv']);
    }

    public function exportCsv(): StreamedResponse
    {
        $rows = AdminUserCreation::with('admin:id,name')->latest('id')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['ID', 'Email', 'Full Name', 'Phone', 'User Type', 'County', 'Status', 'OTP Verified', 'Email Sent', 'Email Opened', 'First Login', 'Expires At', 'Created By']);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->id, $r->email, $r->full_name, $r->phone, $r->user_type, $r->county, $r->status,
                    $r->otp_verified_at?->toDateTimeString(),
                    $r->welcome_email_sent_at?->toDateTimeString(),
                    $r->welcome_email_opened_at?->toDateTimeString(),
                    $r->first_login_at?->toDateTimeString(),
                    $r->expires_at?->toDateTimeString(),
                    $r->admin?->name ?? 'System',
                ]);
            }
            fclose($out);
        }, 'admin-created-users-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function resendWelcome(AdminUserCreation $creation): RedirectResponse
    {
        $user = $creation->user;
        if (! $user) {
            return back()->with('error', 'Linked user record was deleted.');
        }

        $plain = $creation->decryptedTemporaryPassword();
        if (! $plain) {
            $plain = $this->service->regenerateAndResend($creation);

            return back()->with('success', "Generated fresh temporary password and resent welcome email to {$user->email}.")
                ->with('last_created_credentials', [
                    'email' => $user->email,
                    'name' => $user->name,
                    'role' => $user->role,
                    'password' => $plain,
                ]);
        }

        $this->service->dispatchWelcomeNotifications($creation, $user, $plain, true, false, false);

        return back()->with('success', "Resent welcome credentials email to {$user->email}.");
    }

    public function resetPassword(AdminUserCreation $creation): RedirectResponse
    {
        $plain = $this->service->regenerateAndResend($creation);
        AuditLog::record('admin.user_temp_password_reset', "Reset temporary password for {$creation->email}");

        return back()->with('success', "Regenerated temporary password and emailed {$creation->email}.")
            ->with('last_created_credentials', [
                'email' => $creation->email,
                'name' => $creation->full_name,
                'role' => $creation->user_type,
                'password' => $plain,
            ]);
    }

    public function revoke(AdminUserCreation $creation): RedirectResponse
    {
        $creation->forceFill(['status' => 'revoked'])->save();
        if ($creation->user) {
            $creation->user->forceFill(['status' => 'suspended'])->save();
        }
        AuditLog::record('admin.user_creation_revoked', "Revoked admin-created invite for {$creation->email}");

        return back()->with('success', "Revoked access for {$creation->email}.");
    }

    public function reactivate(AdminUserCreation $creation): RedirectResponse
    {
        $days = max(1, (int) ($this->service->settings()->default_account_expiry_days ?: 30));
        $creation->forceFill([
            'status' => $creation->first_login_at ? 'active' : 'pending',
            'expires_at' => now()->addDays($days),
        ])->save();
        if ($creation->user) {
            $creation->user->forceFill(['status' => 'active'])->save();
        }

        return back()->with('success', "Reactivated {$creation->email} (expires in {$days} days if not signed in).");
    }

    public function settings(): View
    {
        $settings = AdminUserCreationSetting::current();
        $userTypes = Schema::hasTable('user_types')
            ? UserType::orderBy('sort_order')->get()
            : collect();

        return view('admin.settings.user-creation', compact('settings', 'userTypes'));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'welcome_email_subject' => ['required', 'string', 'max:200'],
            'welcome_email_template' => ['required', 'string'],
            'welcome_email_template_sw' => ['nullable', 'string'],
            'default_account_expiry_days' => ['required', 'integer', 'min:1', 'max:365'],
            'password_length' => ['required', 'integer', 'min:10', 'max:32'],
            'max_creations_per_hour' => ['required', 'integer', 'min:1', 'max:5000'],
            'ip_allowlist_text' => ['nullable', 'string', 'max:2000'],
            'default_agent_coupon_percent' => ['required', 'numeric', 'min:1', 'max:80'],
        ]);

        $settings = AdminUserCreationSetting::current();
        $settings->update($data + [
            'default_send_welcome_email' => $request->boolean('default_send_welcome_email'),
            'default_send_welcome_sms' => $request->boolean('default_send_welcome_sms'),
            'default_send_welcome_whatsapp' => $request->boolean('default_send_welcome_whatsapp'),
            'default_force_password_change' => $request->boolean('default_force_password_change'),
            'default_otp_bypass' => $request->boolean('default_otp_bypass'),
            'require_2fa_for_bulk' => $request->boolean('require_2fa_for_bulk'),
            'auto_generate_referral_code' => $request->boolean('auto_generate_referral_code'),
            'auto_generate_agent_coupon' => $request->boolean('auto_generate_agent_coupon'),
            'updated_by' => $request->user()?->id,
        ]);

        AuditLog::record('settings.user_creation_updated', 'Updated Admin User Creation & Welcome Email templates');

        return back()->with('success', 'Admin User Creation settings & EN/SW welcome templates saved.');
    }

    public function sendTestEmail(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'test_email' => ['required', 'email'],
            'locale' => ['nullable', 'in:en,sw'],
        ]);

        $settings = AdminUserCreationSetting::current();
        $body = ($data['locale'] ?? 'en') === 'sw' && ! empty($settings->welcome_email_template_sw)
            ? $settings->welcome_email_template_sw
            : ($settings->welcome_email_template ?: AdminUserCreationSetting::defaultEnglishTemplate());

        $rendered = strtr($body, [
            '{name}' => 'Jane Wanjiku (Test)',
            '{email}' => e($data['test_email']),
            '{password}' => 'Tr#9Kp2!mX8Q',
            '{user_type}' => 'Services Referral Partner',
            '{login_url}' => e(url('/login?welcome=TEST')),
            '{expiry_date}' => now()->addDays(30)->format('d M Y'),
            '{company_name}' => e((string) (\App\Support\BrandingConfig::site()['trade_name'] ?? '')),
            '{support_email}' => \App\Support\BrandingConfig::site()['email_support'],
            '{support_whatsapp}' => (string) (\App\Support\BrandingConfig::site()['whatsapp_number'] ?? ''),
            '{agent_extras}' => '<p><strong>Partner Code:</strong> REM-00999 | <strong>Referral Discount:</strong> <code>REMJANE999</code></p>',
        ]);

        $testWelcomeSubject = '[TEST] '.str_replace('{company_name}', \App\Support\BrandingConfig::site()['trade_name'] ?? config('app.name'), $settings->welcome_email_subject);
        try {
            Mail::send('emails.raw-html-wrapper', [
                'title' => $testWelcomeSubject,
                'banner' => 'Welcome Email Preview',
                'htmlBody' => $rendered,
                'recipientEmail' => $data['test_email'],
            ], function ($m) use ($data, $testWelcomeSubject) {
                $m->to($data['test_email'])->subject($testWelcomeSubject);
            });
        } catch (\Throwable $e) {
            return back()->with('error', 'Test email failed: '.$e->getMessage());
        }

        return back()->with('success', "Test welcome email dispatched to {$data['test_email']}.");
    }

    public function saveUserType(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:80'],
            'slug' => ['nullable', 'string', 'max:48'],
            'role' => ['required', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:300'],
            'redirect_after_login' => ['required', 'string', 'max:120'],
            'withholding_tax_percent' => ['required', 'numeric', 'min:0', 'max:50'],
            'inquiry_rate_limit_daily' => ['required', 'integer', 'min:1', 'max:10000'],
            'icon' => ['nullable', 'string', 'max:16'],
            'color' => ['nullable', 'string', 'max:20'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $slug = Str::slug($data['slug'] ?: $data['name'], '_');
        $payload = [
            'name' => $data['name'],
            'slug' => $slug,
            'role' => $data['role'],
            'description' => $data['description'] ?? null,
            'requires_kyc' => $request->boolean('requires_kyc'),
            'has_public_profile' => $data['role'] === 'sales_agent' ? false : $request->boolean('has_public_profile'),
            'requires_verification_to_post' => $request->boolean('requires_verification_to_post'),
            'can_earn_commission' => $request->boolean('can_earn_commission'),
            'has_coupon' => $request->boolean('has_coupon'),
            'default_package_slug' => null,
            'redirect_after_login' => $data['redirect_after_login'],
            'withholding_tax_percent' => $data['withholding_tax_percent'],
            'inquiry_rate_limit_daily' => $data['inquiry_rate_limit_daily'],
            'icon' => $data['icon'] ?: '👤',
            'color' => $data['color'] ?: '#0b1325',
            'is_active' => $request->boolean('is_active', true),
            'sort_order' => $data['sort_order'] ?? 20,
        ];

        if (! empty($data['id'])) {
            UserType::where('id', $data['id'])->update($payload);
        } else {
            UserType::updateOrCreate(['slug' => $slug], $payload);
        }

        return back()->with('success', "Saved user type \"{$data['name']}\".");
    }

    /**
     * 1×1 transparent GIF pixel recording welcome email open timestamp.
     */
    public function openPixel(string $token): Response
    {
        try {
            if (Schema::hasTable('admin_user_creations')) {
                AdminUserCreation::where('tracking_token', $token)
                    ->whereNull('welcome_email_opened_at')
                    ->update(['welcome_email_opened_at' => now()]);
            }
        } catch (\Throwable) {
        }

        $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');

        return response($gif, 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }
}
