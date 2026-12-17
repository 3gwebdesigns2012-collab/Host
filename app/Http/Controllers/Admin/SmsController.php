<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ProfessionalProfile;
use App\Models\Setting;
use App\Models\SmsLog;
use App\Models\User;
use App\Services\Sms\SmsManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin SMS Center:
 * - Select active SMS provider (Vertext or Africa's Talking)
 * - Check live Vertext balance (GET https://api.vertext.co.ke/v1/sms/balance)
 * - Send Single SMS (POST https://api.vertext.co.ke/v1/sms/send)
 * - Send Bulk SMS Campaign (POST https://api.vertext.co.ke/v1/sms/bulk)
 * - Search legal database SMS archive by phone number & date range
 * - Export ALL or date-range filtered SMS records as CSV
 * - STRICT 3 SMS per page pagination (1, 2, 3 ... last + Previous/Next buttons)
 */
class SmsController extends Controller
{
    public function __construct(
        protected SmsManager $smsManager,
    ) {}

    public function index(Request $request): View
    {
        $phone = trim((string) $request->query('phone', ''));
        $from = $request->query('from');
        $to = $request->query('to');
        $provider = $request->query('provider');
        $type = $request->query('type');

        $query = SmsLog::with(['user:id,name,email', 'sender:id,name'])
            ->filterPhone($phone)
            ->dateRange($from, $to);

        if ($provider && in_array($provider, ['vertext', 'africastalking', 'twilio'], true)) {
            $query->where('provider', $provider);
        }
        if ($type && in_array($type, ['otp', 'single', 'bulk', 'lead_alert', 'reminder', 'system'], true)) {
            $query->where('type', $type);
        }

        // Strict requirement: 3 SMS logs per page with numbered pages 1,2,3..last + Prev/Next
        $smsLogs = $query->orderByDesc('id')->paginate(3)->withQueryString();

        $activeProvider = $this->smsManager->activeProviderName();
        $stats = [
            'total' => SmsLog::query()->count(),
            'sent' => SmsLog::query()->where('status', 'sent')->count(),
            'otp' => SmsLog::query()->where('type', 'otp')->count(),
            'bulk' => SmsLog::query()->where('type', 'bulk')->count(),
            'failed' => SmsLog::query()->where('status', 'failed')->count(),
        ];

        $vertextConfigured = trim((string) Setting::getValue('sms.vertext_api_key', '')) !== '';
        $atConfigured = trim((string) Setting::getValue('sms.at_api_key', '')) !== '';

        // Show the last result fetched by the "Check Balance" button only.
        // Do NOT call the gateway during a page render: one hung upstream request
        // stalled a PHP worker, and on shared hosting that surfaced as HTTP 504 on
        // the following POST (saving Africa's Talking settings).
        $balance = session('sms_balance_cache');

        return view('admin.sms.index', compact(
            'smsLogs',
            'activeProvider',
            'stats',
            'phone',
            'from',
            'to',
            'provider',
            'type',
            'vertextConfigured',
            'atConfigured',
            'balance'
        ));
    }

    public function setActiveProvider(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'active_provider' => 'required|in:vertext,africastalking',
            'vertext_api_key' => 'nullable|string|max:255',
            'vertext_base_url' => 'nullable|url|max:255',
            'at_username' => 'nullable|string|max:120',
            'at_api_key' => 'nullable|string|max:255',
            'at_sender_id' => 'nullable|string|max:40',
            'twilio_fallback_enabled' => 'nullable|boolean',
        ]);

        // Warm the settings map once. Each setValue() normally busts the cache, so
        // writing six keys re-read the entire settings table six times.
        Setting::getValue('sms.active_provider');

        Setting::setValue('sms.active_provider', $data['active_provider'], 'sms');
        if (! empty($data['vertext_api_key'])) {
            Setting::setValue('sms.vertext_api_key', trim($data['vertext_api_key']), 'sms', 'secret', true);
        }
        if (! empty($data['vertext_base_url'])) {
            Setting::setValue('sms.vertext_base_url', rtrim(trim($data['vertext_base_url']), '/'), 'sms');
        }
        if (isset($data['at_username']) && $data['at_username'] !== '') {
            Setting::setValue('sms.at_username', trim($data['at_username']), 'sms');
        }
        if (! empty($data['at_api_key'])) {
            Setting::setValue('sms.at_api_key', trim($data['at_api_key']), 'sms', 'secret', true);
        }
        if (array_key_exists('at_sender_id', $data) && $data['at_sender_id'] !== null) {
            Setting::setValue('sms.at_sender_id', trim($data['at_sender_id']), 'sms');
        }
        Setting::setValue('sms.twilio_fallback_enabled', $request->boolean('twilio_fallback_enabled'), 'sms', 'boolean');

        // One authoritatives flush: the next page render must see the new keys,
        // otherwise "still connected" appears to persist after saving.
        Setting::clearCache();

        AuditLog::record('sms.provider_updated', "Active SMS sender set to {$data['active_provider']}");

        return back()->with('success', 'Active SMS provider updated to '.($data['active_provider'] === 'vertext' ? 'Vertext Kenya' : "Africa's Talking").' (applies to single & bulk sends; OTP always uses single-recipient endpoint).');
    }

    public function checkBalance(Request $request): JsonResponse|RedirectResponse
    {
        $target = $request->query('provider', $this->smsManager->activeProviderName());

        try {
            $result = $this->smsManager->checkBalance($target);
        } catch (\Throwable $e) {
            $result = [
                'success' => false,
                'provider' => $target,
                'balance' => null,
                'currency' => 'KES',
                'units' => null,
                'message' => 'Balance check failed: '.$e->getMessage(),
                'raw' => [],
            ];
        }

        session(['sms_balance_cache' => $result]);

        if ($request->expectsJson()) {
            return response()->json($result);
        }

        $msg = ! empty($result['success'])
            ? strtoupper((string) $result['provider'])." Balance: {$result['currency']} {$result['balance']}"
            : strtoupper((string) $result['provider']).' Balance Check: '.($result['message'] ?? 'Unable to fetch balance');

        return back()->with(! empty($result['success']) ? 'success' : 'warning', $msg);
    }

    /**
     * Environment diagnostics for the SMS gateway.
     *
     * A 504 on a settings POST is almost never the settings code — it is the
     * PHP-FPM/LiteSpeed worker pool being exhausted. This page reports the
     * numbers an operator needs to prove or disprove that, without touching
     * the database or the gateway on load.
     */
    public function diagnostics(): View
    {
        $timeouts = [];
        foreach (['max_execution_time', 'default_socket_timeout', 'max_input_time', 'memory_limit'] as $key) {
            $timeouts[$key] = (string) ini_get($key);
        }

        $fpm = [];
        if (function_exists('fpm_get_status')) {
            try {
                $status = @fpm_get_status();
                if (is_array($status)) {
                    $fpm = [
                        'active_processes' => $status['active-processes'] ?? null,
                        'idle_processes' => $status['idle-processes'] ?? null,
                        'total_processes' => $status['total-processes'] ?? null,
                        'listen_queue' => $status['listen-queue'] ?? null,
                        'max_listen_queue' => $status['max-listen-queue'] ?? null,
                        'slow_requests' => $status['slow-requests'] ?? null,
                    ];
                }
            } catch (\Throwable) {
                $fpm = [];
            }
        }

        return view('admin.sms.diagnostics', [
            'ini' => $timeouts,
            'fpm' => $fpm,
            'serverSoftware' => (string) ($_SERVER['SERVER_SOFTWARE'] ?? 'unknown'),
            'phpVersion' => PHP_VERSION,
            'sapi' => PHP_SAPI,
            'activeProvider' => $this->smsManager->activeProviderName(),
            'vertextConfigured' => trim((string) Setting::getValue('sms.vertext_api_key', '')) !== '',
            'atConfigured' => trim((string) Setting::getValue('sms.at_api_key', '')) !== '',
            'atUsername' => (string) Setting::getValue('sms.at_username', ''),
            'atSenderId' => (string) Setting::getValue('sms.at_sender_id', ''),
            'lastBalance' => session('sms_balance_cache'),
        ]);
    }

    public function sendSingle(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'to' => 'required|string|min:9|max:24',
            'message' => 'required|string|min:1|max:1000',
        ]);

        $log = $this->smsManager->sendSingle(
            to: $data['to'],
            message: $data['message'],
            type: 'single',
            sentBy: auth()->id()
        );

        AuditLog::record('sms.single_sent', "Single SMS sent to {$log->recipient_phone} via {$log->provider} ({$log->status})", $log);

        $ok = in_array($log->status, ['sent', 'simulated'], true);

        return back()->with(
            $ok ? 'success' : 'error',
            $ok
                ? "Single SMS {$log->status} to {$log->recipient_phone} via ".strtoupper($log->provider)." ({$log->endpoint}). Saved to legal SMS log #{$log->id}."
                : 'SMS failed: '.($log->error_message ?: 'Unknown gateway error')." (logged #{$log->id})."
        );
    }

    public function sendBulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'recipients' => 'nullable|string',
            'segment' => 'nullable|in:manual,verified_providers,all_providers,recent_clients',
            'campaign' => 'required|string|max:120',
            'message' => 'required|string|min:1|max:1000',
        ]);

        $numbers = [];
        if (! empty($data['recipients'])) {
            $rawParts = preg_split('/[\s,;]+/', $data['recipients']) ?: [];
            foreach ($rawParts as $part) {
                $clean = preg_replace('/[^0-9+]/', '', trim($part));
                if (strlen($clean) >= 9) {
                    $numbers[] = $clean;
                }
            }
        }

        $segment = $data['segment'] ?? 'manual';
        if ($segment === 'verified_providers') {
            $providerIds = ProfessionalProfile::query()->where('kyc_status', 'approved')->whereHas('user', fn ($query) => $query->where('status', 'active'))->pluck('user_id')->filter()->unique();
            $numbers = array_merge($numbers, User::query()->whereIn('id', $providerIds)->whereNotNull('phone')->pluck('phone')->all());
        } elseif ($segment === 'all_providers') {
            $providerIds = ProfessionalProfile::query()->whereHas('user', fn ($query) => $query->where('status', 'active'))->pluck('user_id')->filter()->unique();
            $numbers = array_merge($numbers, User::query()->whereIn('id', $providerIds)->whereNotNull('phone')->pluck('phone')->all());
        } elseif ($segment === 'recent_clients') {
            $numbers = array_merge($numbers, User::query()->whereIn('role', [...User::CLIENT_ROLE_ALIASES, ...User::ORGANIZATION_ROLE_ALIASES])->where('status', 'active')->whereNotNull('phone')->latest('id')->limit(200)->pluck('phone')->all());
        }

        $numbers = array_values(array_unique(array_filter($numbers)));
        if ($numbers === []) {
            return back()->withInput()->withErrors(['recipients' => 'Provide at least one valid phone number or select a recipient segment.']);
        }

        $dispatch = $this->smsManager->sendBulk(
            recipients: $numbers,
            message: $data['message'],
            campaign: $data['campaign'],
            sentBy: auth()->id()
        );

        $count = count($dispatch['logs']);
        $status = $dispatch['result']['status'] ?? 'sent';
        AuditLog::record('sms.bulk_sent', "Bulk SMS campaign '{$data['campaign']}' to {$count} recipients via {$dispatch['provider']} ({$status})");

        return back()->with(
            in_array($status, ['sent', 'simulated'], true) ? 'success' : 'error',
            "Bulk SMS campaign '{$data['campaign']}' ({$count} recipients) {$status} via ".strtoupper($dispatch['provider']).'. Every recipient message logged in database.'
        );
    }

    /**
     * Export ALL SMS records or per date range / phone filter as CSV for legal & audit retention.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $scope = $request->query('scope', 'filtered'); // 'all' or 'filtered'
        $query = SmsLog::query()->orderByDesc('id');

        if ($scope !== 'all') {
            $query->filterPhone($request->query('phone'))
                ->dateRange($request->query('from'), $request->query('to'));
            if ($request->filled('provider')) {
                $query->where('provider', $request->query('provider'));
            }
            if ($request->filled('type')) {
                $query->where('type', $request->query('type'));
            }
        }

        $filename = 'remitova-sms-logs-'.($scope === 'all' ? 'all' : ($request->query('from', 'start').'-to-'.$request->query('to', now()->toDateString()))).'.csv';
        AuditLog::record('sms.exported_csv', "Exported SMS audit CSV ({$filename})");

        return response()->streamDownload(static function () use ($query): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['ID', 'Date/Time', 'Recipient Phone', 'Type', 'Campaign', 'Provider', 'Endpoint', 'Status', 'Provider Message ID', 'HTTP Status', 'Cost (KES)', 'Message', 'Error', 'IP Address']);

            $query->chunk(500, static function ($rows) use ($out): void {
                foreach ($rows as $row) {
                    fputcsv($out, [
                        $row->id,
                        optional($row->created_at)->format('Y-m-d H:i:s'),
                        $row->recipient_phone,
                        $row->type,
                        $row->campaign ?? '',
                        $row->provider,
                        $row->endpoint ?? '',
                        $row->status,
                        $row->provider_message_id ?? '',
                        $row->http_status ?? '',
                        $row->cost ?? '',
                        $row->message,
                        $row->error_message ?? '',
                        $row->ip_address ?? '',
                    ]);
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
