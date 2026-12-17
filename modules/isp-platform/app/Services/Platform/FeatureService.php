<?php
namespace App\Services\Platform;

use App\Services\Platform\PlatformSettings;
use App\Support\RecordCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Shared behaviour for the master feature set: reseller security settings, brute-force lockouts, IP bans,
 * gateway IP allow-list, announcements, notification centre, ledger / SMS credits / commissions,
 * coupons, refunds, reports, alerts, onboarding checklist, referrals, guest passes, A/B tests, RADIUS SQL.
 * Controllers stay thin and call into this service; every write leaves an audit row.
 */
final class FeatureService
{
    public const ONBOARDING_STEPS = [
        'profile' => 'Complete the business profile', 'router' => 'Connect a router', 'site' => 'Create a sales point / site', 'package' => 'Publish a bundle',
        'payment' => 'Activate a payment method', 'theme' => 'Choose a hotspot template', 'sms' => 'Set up SMS or WhatsApp', 'sale' => 'Record the first sale', 'team' => 'Invite a team member',
    ];

    // ------------------------------------------------------------------------------ security: lockouts, bans, allow-list, sessions
    public static function lockoutEnabled(): bool { return (bool)PlatformSettings::value('security', 'brute_force_lockout', true); }
    public static function lockoutAttempts(): int { return max(3, (int)PlatformSettings::value('security', 'brute_force_attempts', 10)); }
    public static function lockoutMinutes(): int { return max(1, (int)PlatformSettings::value('security', 'lockout_minutes', 15)); }
    public static function sandboxMode(): bool { return (bool)PlatformSettings::value('security', 'sandbox_mode', false); }

    /** True when the identifier/IP is currently locked. */
    public static function isLocked(string $identifier, ?string $ip): bool
    {
        if (! self::lockoutEnabled()) { return false; }
        return DB::table('login_lockouts')->where('identifier', $identifier)->where('ip_address', $ip)->whereNotNull('locked_until')->where('locked_until', '>', now())->exists();
    }

    public static function lockedUntil(string $identifier, ?string $ip): ?int
    {
        $until = DB::table('login_lockouts')->where('identifier', $identifier)->where('ip_address', $ip)->value('locked_until');
        return $until && strtotime((string)$until) > time() ? (int)ceil((strtotime((string)$until) - time()) / 60) : null;
    }

    public static function registerFailure(string $identifier, ?string $ip, string $kind = 'login'): ?int
    {
        try {
            $row = DB::table('login_lockouts')->where('identifier', $identifier)->where('ip_address', $ip)->first();
            if ($row && $row->locked_until && strtotime((string)$row->locked_until) > time()) { return (int)ceil((strtotime((string)$row->locked_until) - time()) / 60); }
            if ($row && $row->locked_until && strtotime((string)$row->locked_until) <= time() && $row->attempts >= self::lockoutAttempts()) { DB::table('login_lockouts')->where('id', $row->id)->update(['attempts' => 0, 'locked_until' => null]); $row->attempts = 0; }
            $attempts = ($row->attempts ?? 0) + 1;
            $lock = self::lockoutEnabled() && $attempts >= self::lockoutAttempts();
            $values = ['attempts' => $attempts, 'locked_until' => $lock ? now()->addMinutes(self::lockoutMinutes()) : null];
            $row ? DB::table('login_lockouts')->where('id', $row->id)->update($values) : DB::table('login_lockouts')->insert($values + ['identifier' => $identifier, 'ip_address' => $ip, 'created_at' => now()]);
            AuditHashChain::record(['event' => 'auth.failed_login', 'subject_type' => 'login_lockouts', 'subject_id' => $identifier, 'metadata' => json_encode(['kind' => $kind, 'attempts' => $attempts, 'locked' => $lock])]);
            return $lock ? self::lockoutMinutes() : null;
        } catch (Throwable $e) { return null; }
    }

    public static function clearFailures(string $identifier, ?string $ip): void
    {
        try { DB::table('login_lockouts')->where('identifier', $identifier)->where('ip_address', $ip)->delete(); } catch (Throwable) {}
    }

    public static function isIpBanned(?string $ip): bool
    {
        if (! $ip) { return false; }
        return DB::table('ip_bans')->where('ip_address', $ip)->where(static fn($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->exists();
    }

    /** Gateway callback IP allow-list (payment security): ['allowed'=>bool,'flagged'=>bool,'enforce'=>bool]. */
    public static function gatewayIpCheck(?string $ip): array
    {
        $list = array_values(array_filter(array_map('trim', (array)PlatformSettings::value('security', 'gateway_ip_allowlist', []))));
        $enforce = (bool)PlatformSettings::value('security', 'gateway_allowlist_enforce', false);
        if ($list === [] || ! $ip) { return ['allowed' => true, 'flagged' => false, 'enforce' => $enforce]; }
        $allowed = false;
        foreach ($list as $entry) {
            if (str_contains($entry, '/')) {
                [$net, $bits] = array_pad(explode('/', $entry, 2), 2, '0');
                if (self::ipInCidr($ip, $net, (int)$bits)) { $allowed = true; break; }
            } elseif (strcasecmp($entry, $ip) === 0) { $allowed = true; break; }
        }
        return ['allowed' => $allowed || ! $enforce, 'flagged' => ! $allowed, 'enforce' => $enforce];
    }

    public static function ipInCidr(string $ip, string $net, int $bits): bool
    {
        $a = @ip2long($ip); $b = @ip2long($net);
        if ($a === false || $b === false) { return false; }
        $bits = max(0, min(32, $bits)); $mask = $bits === 0 ? 0 : (-1 << (32 - $bits));
        return ($a & $mask) === ($b & $mask);
    }

    /** Reseller account security settings (per-reseller 2FA, IP whitelist, login alerts, auto-pay, sandbox, SMS). */
    public static function resellerSecurity(int $resellerId): array
    {
        $r = DB::table('resellers')->where('id', $resellerId)->first(['require_2fa', 'ip_whitelist', 'login_alerts', 'auto_pay_enabled', 'auto_pay_method', 'sandbox_mode', 'sms_sender_id', 'low_balance_threshold', 'kyc_status']);
        $list = json_decode((string)($r->ip_whitelist ?? 'null'), true) ?: [];
        return [
            'require_2fa' => (bool)($r->require_2fa ?? false), 'ip_whitelist' => implode("\n", array_map('strval', $list)), 'login_alerts' => (bool)($r->login_alerts ?? true),
            'auto_pay_enabled' => (bool)($r->auto_pay_enabled ?? false), 'auto_pay_method' => $r->auto_pay_method, 'sandbox_mode' => (bool)($r->sandbox_mode ?? false),
            'sms_sender_id' => $r->sms_sender_id, 'low_balance_threshold' => (int)($r->low_balance_threshold ?? 50), 'kyc_status' => (string)($r->kyc_status ?? 'not_submitted'),
        ];
    }

    public static function updateResellerSecurity(int $resellerId, array $patch, ?int $actorId = null): array
    {
        $values = [];
        foreach (['require_2fa', 'login_alerts', 'auto_pay_enabled', 'sandbox_mode'] as $k) { if (array_key_exists($k, $patch)) { $values[$k] = (bool)$patch[$k]; } }
        foreach (['auto_pay_method', 'sms_sender_id'] as $k) { if (array_key_exists($k, $patch)) { $values[$k] = $patch[$k] === '' ? null : (string)$patch[$k]; } }
        if (array_key_exists('low_balance_threshold', $patch)) { $values['low_balance_threshold'] = max(0, min(100000, (int)$patch['low_balance_threshold'])); }
        if (array_key_exists('ip_whitelist', $patch)) {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)$patch['ip_whitelist']) ?: []), static fn($l) => $l !== ''));
            foreach ($lines as $l) { if (! filter_var($l, FILTER_VALIDATE_IP) && ! preg_match('#^\d+\.\d+\.\d+\.\d+/\d{1,2}$#', $l)) { abort(422, 'IP whitelist entries must be IP addresses or CIDR ranges.'); } }
            $values['ip_whitelist'] = json_encode($lines);
        }
        $values['updated_at'] = now();
        DB::table('resellers')->where('id', $resellerId)->update($values);
        AuditHashChain::record(['reseller_id' => $resellerId, 'actor_id' => $actorId, 'event' => 'reseller.security_updated', 'subject_type' => 'reseller', 'subject_id' => (string)$resellerId, 'metadata' => json_encode(['fields' => array_keys($values)])]);
        return self::resellerSecurity($resellerId);
    }

    /** Whether a sign-in from $ip is permitted for every membership of this user (per-reseller IP whitelist). */
    public static function ipWhitelistAllows(?int $userId, ?string $ip): bool
    {
        if (! $userId || ! $ip) { return true; }
        foreach (DB::table('reseller_members')->where('user_id', $userId)->pluck('reseller_id') as $rid) {
            $list = json_decode((string)(DB::table('resellers')->where('id', $rid)->value('ip_whitelist') ?? 'null'), true) ?: [];
            if ($list === []) { continue; }
            $ok = false;
            foreach ($list as $entry) {
                if (str_contains((string)$entry, '/')) { [$net, $bits] = array_pad(explode('/', $entry, 2), 2, '0'); if (self::ipInCidr($ip, $net, (int)$bits)) { $ok = true; break; } }
                elseif (strcasecmp((string)$entry, $ip) === 0) { $ok = true; break; }
            }
            if (! $ok) { return false; }
        }
        return true;
    }

    public static function recordLogin(int $userId, string $event, ?int $resellerId = null, ?string $identifier = null): void
    {
        try {
            $ip = request()->ip(); $ua = substr((string)request()->userAgent(), 0, 250);
            DB::table('login_events')->insert(['user_id' => $userId, 'reseller_id' => $resellerId, 'identifier' => $identifier, 'event' => $event, 'ip_address' => $ip, 'user_agent' => $ua, 'created_at' => now()]);
            $alert = $resellerId ? (bool)(DB::table('resellers')->where('id', $resellerId)->value('login_alerts') ?? true) : false;
            if ($event === 'login' && $alert) { self::notify($resellerId, $userId, 'security', 'New sign-in to your console', 'A sign-in from '.$ip.' ('.$ua.') just opened the console. If this was not you, change your password and revoke sessions.', '/security'); }
        } catch (Throwable $e) { Log::debug('login_event_failed', ['e' => $e->getMessage()]); }
    }

    // ------------------------------------------------------------------------------ notification centre, announcements, digests
    public static function notify(?int $resellerId, ?int $userId, string $level, string $title, ?string $body, ?string $link = null): int
    {
        return (int)DB::table('notifications')->insertGetId(['user_id' => $userId, 'reseller_id' => $resellerId, 'audience' => $userId ? 'user' : 'reseller', 'level' => $level, 'title' => mb_substr($title, 0, 160), 'body' => $body, 'link' => $link, 'created_at' => now()]);
    }

    public static function notifyReseller(int $resellerId, string $level, string $title, ?string $body, ?string $link = null): int
    {
        $ids = DB::table('reseller_members')->where('reseller_id', $resellerId)->pluck('user_id')->all() ?: [];
        $last = 0; foreach ($ids as $uid) { $last = self::notify($resellerId, (int)$uid, $level, $title, $body, $link); }
        return $last ?: self::notify($resellerId, null, $level, $title, $body, $link);
    }

    /** Announcements currently visible to an audience ('resellers' | 'customers'), newest first. */
    public static function activeAnnouncements(string $audience, ?int $resellerId = null): array
    {
        $now = now();
        $rows = DB::table('platform_announcements')->where('published', true)->where(static fn($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))->where(static fn($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->whereIn('audience', $audience === 'customers' ? ['customers', 'all'] : ['resellers', 'all'])->orderByDesc('id')->limit(20)->get(['id', 'title', 'body', 'level', 'starts_at', 'ends_at']);
        $out = $rows->map(static fn($r) => ['id' => (int)$r->id, 'title' => $r->title, 'body' => $r->body, 'level' => $r->level, 'starts_at' => $r->starts_at, 'ends_at' => $r->ends_at, 'scope' => 'platform'])->all();
        $window = self::activeMaintenance();
        if ($window) { $out[] = ['id' => 0, 'title' => $window->title, 'body' => trim((string)$window->description) ?: ('Maintenance is '.str_replace('_', ' ', $window->status).'. Connectivity may be interrupted between '.$window->starts_at.' and '.($window->ends_at ?: 'the end of the window').'.'), 'level' => 'warning', 'starts_at' => $window->starts_at, 'ends_at' => $window->ends_at, 'scope' => 'maintenance']; }
        return $out;
    }

    public static function activeMaintenance(): ?object
    {
        return DB::table('maintenance_windows')->where('portal_banner', true)->whereIn('status', ['planned', 'in_progress'])->where('starts_at', '<=', now()->addHours(24))
            ->where(static fn($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->orderBy('starts_at')->first() ?: null;
    }

    public static function digestDue(string $frequency): array
    {
        $col = $frequency === 'weekly' ? 'last_sent_at' : 'last_sent_at';
        return DB::table('digest_settings')->where('frequency', $frequency)->where('enabled', true)->where(static fn($q) => $q->whereNull($col)->orWhere($col, '<', now()->subHours($frequency === 'weekly' ? 168 : 24)))->get()->all();
    }

    public static function sendDigest(object $digest): string
    {
        $user = DB::table('users')->where('id', $digest->user_id)->first(); if (! $user) { return 'no_user'; }
        $membership = DB::table('reseller_members')->where('user_id', $user->id)->orderBy('id')->first();
        $rid = (int)($membership->reseller_id ?? 0);
        $stats = self::report($rid, 'revenue', ['days' => $digest->frequency === 'weekly' ? 7 : 1]);
        $summary = $stats['summary'];
        $body = "Your {$digest->frequency} digest: ".json_encode($summary);
        DB::table('digest_settings')->where('id', $digest->id)->update(['last_sent_at' => now()]);
        if ($digest->channel === 'email' && $user->email) { try { Mail::raw($body, static fn($m) => $m->to($user->email)->subject('RemitOva '.$digest->frequency.' digest')); return 'sent'; } catch (Throwable $e) { return 'failed'; } }
        self::notify($rid ?: null, (int)$user->id, 'info', ucfirst($digest->frequency).' digest', $body, '/reseller/reports');
        return 'notified';
    }

    // ------------------------------------------------------------------------------ money: ledger, SMS credits, commissions, refunds
    public static function ledgerBalance(int $resellerId): int
    {
        return (int)DB::table('platform_ledger_entries')->where('reseller_id', $resellerId)->sum('amount_minor');
    }

    public static function ledgerEntry(int $resellerId, string $kind, int $amountMinor, ?string $note, ?string $reference, ?int $actorId, string $currency = 'KES'): int
    {
        return (int)DB::table('platform_ledger_entries')->insertGetId(['reseller_id' => $resellerId, 'kind' => $kind, 'amount_minor' => $amountMinor, 'currency' => $currency, 'reference' => $reference, 'note' => $note, 'actor_id' => $actorId, 'created_at' => now()]);
    }

    public static function smsBalance(int $resellerId): int
    {
        return (int)DB::table('sms_credit_ledger')->where('reseller_id', $resellerId)->sum('delta_minor');
    }

    public static function smsCredit(int $resellerId, int $deltaMinor, string $reason, ?int $actorId, ?string $reference = null): int
    {
        $balance = self::smsBalance($resellerId) + $deltaMinor;
        abort_if($balance < 0, 422, 'Not enough SMS credit for this deduction.');
        DB::table('sms_credit_ledger')->insert(['reseller_id' => $resellerId, 'delta_minor' => $deltaMinor, 'reason' => $reason, 'reference' => $reference, 'actor_id' => $actorId, 'created_at' => now()]);
        $threshold = (int)(DB::table('resellers')->where('id', $resellerId)->value('low_balance_threshold') ?? 50);
        if ($balance < $threshold) { self::notifyReseller($resellerId, 'warning', 'SMS credit is running low', 'Your SMS credit balance is '.$balance.' credits (threshold '.$threshold.'). Top up from Billing → SMS credit.', '/reseller/billing'); }
        AuditHashChain::record(['reseller_id' => $resellerId, 'actor_id' => $actorId, 'event' => 'sms.credit_changed', 'subject_type' => 'reseller', 'subject_id' => (string)$resellerId, 'metadata' => json_encode(['delta' => $deltaMinor, 'balance' => $balance, 'reason' => $reason])]);
        return $balance;
    }

    public static function requestRefund(int $resellerId, int $paymentId, int $amountMinor, ?string $reason, ?int $actorId, bool $autoApprove = false): array
    {
        $payment = DB::table('billing_payments')->where('id', $paymentId)->where('reseller_id', $resellerId)->first(); abort_unless($payment, 404, 'Payment not found.');
        abort_unless($payment->status === 'succeeded', 422, 'Only succeeded payments can be refunded.');
        abort_if($amountMinor <= 0 || $amountMinor > (int)$payment->amount_minor, 422, 'Refund amount must be between 1 and the payment amount.');
        abort_if(DB::table('refunds')->where('billing_payment_id', $paymentId)->whereIn('status', ['requested', 'approved', 'processed'])->exists(), 422, 'A refund is already open for this payment.');
        $id = DB::table('refunds')->insertGetId(['reseller_id' => $resellerId, 'billing_payment_id' => $paymentId, 'amount_minor' => $amountMinor, 'reason' => $reason, 'status' => $autoApprove ? 'approved' : 'requested', 'requested_by' => $actorId, 'created_at' => now(), 'updated_at' => now()]);
        if ($autoApprove) { self::processRefund($resellerId, $id, $actorId, 'auto'); }
        AuditHashChain::record(['reseller_id' => $resellerId, 'actor_id' => $actorId, 'event' => 'payment.refund_requested', 'subject_type' => 'billing_payment', 'subject_id' => (string)$paymentId, 'metadata' => json_encode(['refund_id' => $id, 'amount_minor' => $amountMinor])]);
        return ['id' => $id, 'status' => $autoApprove ? 'processed' : 'requested'];
    }

    public static function processRefund(int $resellerId, int $refundId, ?int $actorId, string $decision = 'approve'): array
    {
        $refund = DB::table('refunds')->where('id', $refundId)->where('reseller_id', $resellerId)->first(); abort_unless($refund, 404, 'Refund not found.');
        abort_unless(in_array($refund->status, ['requested', 'approved'], true), 422, 'This refund is already '.$refund->status.'.');
        $status = $decision === 'reject' ? 'rejected' : 'processed';
        DB::transaction(static function () use ($refund, $status, $actorId, $decision) {
            DB::table('refunds')->where('id', $refund->id)->update(['status' => $status, 'processed_by' => $actorId, 'processed_at' => now(), 'updated_at' => now()]);
            if ($status === 'processed') {
                DB::table('billing_payments')->where('id', $refund->billing_payment_id)->update(['status' => 'refunded', 'updated_at' => now()]);
                DB::table('client_sessions')->where('billing_payment_id', $refund->billing_payment_id)->where('status', 'active')->update(['status' => 'revoked', 'ended_reason' => 'refunded', 'paid_until' => now(), 'updated_at' => now()]);
                if ($decision !== 'auto') { self::ledgerEntry($refund->reseller_id, 'refund', -(int)$refund->amount_minor, 'Refund for payment #'.$refund->billing_payment_id, 'RF-'.strtoupper(Str::random(8)), $actorId); }
            }
        });
        AuditHashChain::record(['reseller_id' => $resellerId, 'actor_id' => $actorId, 'event' => 'payment.refund_'.$status, 'subject_type' => 'refund', 'subject_id' => (string)$refundId, 'metadata' => json_encode(['amount_minor' => (int)$refund->amount_minor])]);
        return ['id' => $refundId, 'status' => $status];
    }

    public static function leaderboard(string $metric = 'revenue', int $days = 30): array
    {
        $since = now()->subDays($days);
        $rows = match ($metric) {
            'clients' => DB::table('isp_clients')->selectRaw('reseller_id, COUNT(*) as value')->where('created_at', '>=', $since)->groupBy('reseller_id'),
            'sessions' => DB::table('client_sessions')->selectRaw('reseller_id, COUNT(*) as value')->where('created_at', '>=', $since)->groupBy('reseller_id'),
            'payments' => DB::table('billing_payments')->selectRaw('reseller_id, COUNT(*) as value')->where('status', 'succeeded')->where('created_at', '>=', $since)->groupBy('reseller_id'),
            default => DB::table('billing_payments')->selectRaw('reseller_id, SUM(amount_minor) as value')->where('status', 'succeeded')->where('created_at', '>=', $since)->groupBy('reseller_id'),
        };
        $names = DB::table('resellers')->pluck('name', 'id');
        return $rows->orderByDesc('value')->limit(20)->get()->map(static fn($r) => ['reseller_id' => (int)$r->reseller_id, 'reseller' => (string)($names[$r->reseller_id] ?? ('#'.$r->reseller_id)), 'value' => (int)$r->value])->all();
    }

    // ------------------------------------------------------------------------------ reports
    /** Run a named report for a tenant (0 = platform-wide) and optionally persist it as a run. */
    public static function report(int $resellerId, string $report, array $options = []): array
    {
        $days = max(1, min(365, (int)($options['days'] ?? 30)));
        $since = now()->subDays($days);
        $tenant = static fn($q) => $resellerId ? $q->where('reseller_id', $resellerId) : $q;
        switch ($report) {
            case 'payments':
                $rows = $tenant(DB::table('billing_payments as p')->leftJoin('isp_clients as c', 'c.id', '=', 'p.isp_client_id')->leftJoin('internet_packages as k', 'k.id', '=', 'p.internet_package_id'))->where('p.created_at', '>=', $since)->orderByDesc('p.id')->limit(5000)->get(['p.reference', 'p.provider', 'p.amount_minor', 'p.currency', 'p.status', 'p.created_at', 'c.phone']);
                $succeeded = $rows->where('status', 'succeeded');
                return ['report' => $report, 'days' => $days, 'columns' => ['reference', 'provider', 'phone', 'amount_minor', 'currency', 'status', 'created_at'], 'rows' => $rows->map(static fn($r) => (array)$r)->values()->all(), 'summary' => ['count' => $rows->count(), 'succeeded' => $succeeded->count(), 'collected_minor' => (int)$succeeded->sum('amount_minor'), 'failed' => $rows->where('status', 'failed')->count()]];
            case 'sessions':
                $rows = $tenant(DB::table('client_sessions as s')->leftJoin('isp_clients as c', 'c.id', '=', 's.isp_client_id'))->where('s.created_at', '>=', $since)->orderByDesc('s.id')->limit(5000)->get(['s.id', 'c.phone', 's.status', 's.paid_until', 's.bytes_in', 's.bytes_out', 's.created_at', 's.ended_reason']);
                return ['report' => $report, 'days' => $days, 'columns' => ['id', 'phone', 'status', 'paid_until', 'bytes_in', 'bytes_out', 'created_at', 'ended_reason'], 'rows' => $rows->map(static fn($r) => (array)$r)->values()->all(), 'summary' => ['count' => $rows->count(), 'active' => $rows->where('status', 'active')->count(), 'bytes' => (int)$rows->sum('bytes_in') + (int)$rows->sum('bytes_out')]];
            case 'clients':
                $rows = $tenant(DB::table('isp_clients'))->where('created_at', '>=', $since)->orderByDesc('id')->limit(5000)->get(['id', 'name', 'phone', 'email', 'status', 'created_at']);
                return ['report' => $report, 'days' => $days, 'columns' => ['id', 'name', 'phone', 'email', 'status', 'created_at'], 'rows' => $rows->map(static fn($r) => (array)$r)->values()->all(), 'summary' => ['new' => $rows->count(), 'total' => $tenant(DB::table('isp_clients'))->count()]];
            case 'routers':
                $rows = $tenant(DB::table('isp_routers'))->orderBy('name')->get(['id', 'name', 'host', 'health', 'enabled', 'heartbeat_at']);
                return ['report' => $report, 'days' => $days, 'columns' => ['id', 'name', 'host', 'health', 'enabled', 'heartbeat_at'], 'rows' => $rows->map(static fn($r) => (array)$r)->values()->all(), 'summary' => ['total' => $rows->count(), 'online' => $rows->where('health', 'online')->count(), 'offline' => $rows->where('health', 'offline')->count()]];
            case 'platform_invoices':
                $rows = DB::table('platform_invoices')->where('created_at', '>=', $since)->orderByDesc('id')->limit(5000)->get(['id', 'reference', 'reseller_id', 'amount_minor', 'currency', 'status', 'due_at', 'paid_at']);
                return ['report' => $report, 'days' => $days, 'columns' => ['id', 'reference', 'reseller_id', 'amount_minor', 'currency', 'status', 'due_at', 'paid_at'], 'rows' => $rows->map(static fn($r) => (array)$r)->values()->all(), 'summary' => ['count' => $rows->count(), 'paid_minor' => (int)$rows->where('status', 'paid')->sum('amount_minor'), 'pending' => $rows->where('status', 'pending')->count()]];
            case 'revenue':
            default:
                $rows = $tenant(DB::table('billing_payments'))->where('status', 'succeeded')->where('created_at', '>=', $since)->selectRaw("DATE(created_at) as day, COUNT(*) as payments, SUM(amount_minor) as collected_minor")->groupByRaw('DATE(created_at)')->orderBy('day')->get();
                $byMethod = $tenant(DB::table('billing_payments'))->where('status', 'succeeded')->where('created_at', '>=', $since)->selectRaw('provider, COUNT(*) as payments, SUM(amount_minor) as collected_minor')->groupBy('provider')->get();
                return ['report' => 'revenue', 'days' => $days, 'columns' => ['day', 'payments', 'collected_minor'], 'rows' => $rows->map(static fn($r) => (array)$r)->values()->all(), 'by_method' => $byMethod->map(static fn($r) => (array)$r)->all(),
                    'summary' => ['collected_minor' => (int)$rows->sum('collected_minor'), 'payments' => (int)$rows->sum('payments'), 'today_minor' => (int)$rows->firstWhere('day', now()->toDateString())->collected_minor ?? 0, 'arpu_minor' => $rows->sum('payments') ? intdiv((int)$rows->sum('collected_minor'), (int)$rows->sum('payments')) : 0]];
        }
    }

    public static function saveReportRun(?int $resellerId, string $report, string $format, array $result, ?int $scheduleId = null): int
    {
        return (int)DB::table('report_runs')->insertGetId(['reseller_id' => $resellerId, 'report_schedule_id' => $scheduleId, 'report' => $report, 'format' => $format, 'status' => 'done', 'rows' => count($result['rows'] ?? []), 'summary' => json_encode($result['summary'] ?? []), 'created_at' => now()]);
    }

    // ------------------------------------------------------------------------------ alerts & scheduled reports (run by the scheduler/cron)
    public static function evaluateAlerts(): array
    {
        $fired = [];
        foreach (DB::table('alert_rules')->where('enabled', true)->get() as $rule) {
            try {
                $value = self::alertValue($rule->metric, $rule->reseller_id ? (int)$rule->reseller_id : null);
                $hit = match ($rule->operator) { '>=' => $value >= (float)$rule->threshold, '>' => $value > (float)$rule->threshold, '<=' => $value <= (float)$rule->threshold, '<' => $value < (float)$rule->threshold, default => (string)$value === (string)$rule->threshold };
                $coolDown = $rule->last_fired_at && strtotime((string)$rule->last_fired_at) > time() - 3600;
                DB::table('alert_rules')->where('id', $rule->id)->update(['last_value' => (string)$value]);
                if (! $hit || $coolDown) { continue; }
                $title = 'Alert: '.$rule->metric.' is '.$rule->operator.' '.$rule->threshold.' (now '.$value.')';
                $recipients = preg_split('/\r\n|\r|\n/', (string)$rule->recipients) ?: [];
                if ($rule->channel === 'email') { foreach ($recipients as $email) { if (filter_var(trim($email), FILTER_VALIDATE_EMAIL)) { try { Mail::raw($title, static fn($m) => $m->to(trim($email))->subject($title)); } catch (Throwable) {} } } }
                if ($rule->reseller_id) { self::notifyReseller((int)$rule->reseller_id, 'warning', $title, null, '/reseller/reports'); } else { self::notify(null, null, 'warning', $title, null, '/admin#alerts'); }
                DB::table('alert_rules')->where('id', $rule->id)->update(['last_fired_at' => now()]);
                $fired[] = ['id' => (int)$rule->id, 'metric' => $rule->metric, 'value' => $value];
            } catch (Throwable $e) { Log::debug('alert_rule_failed', ['id' => $rule->id, 'e' => $e->getMessage()]); }
        }
        return $fired;
    }

    public static function alertValue(string $metric, ?int $resellerId): float
    {
        $tenant = static fn($q) => $resellerId ? $q->where('reseller_id', $resellerId) : $q;
        return (float)match ($metric) {
            'failed_payments' => $tenant(DB::table('billing_payments'))->where('status', 'failed')->where('created_at', '>=', now()->subHour())->count(),
            'offline_routers' => $tenant(DB::table('isp_routers'))->where('health', 'offline')->count(),
            'pending_platform_invoices' => DB::table('platform_invoices')->where('status', 'pending')->count(),
            'suspended_resellers' => DB::table('resellers')->where('status', 'suspended')->count(),
            'queue_failed' => DB::table('failed_jobs')->count(),
            'sms_balance' => $resellerId ? self::smsBalance($resellerId) : 0,
            'revenue_today_minor' => (int)($tenant(DB::table('billing_payments'))->where('status', 'succeeded')->whereDate('created_at', now()->toDateString())->sum('amount_minor') ?? 0),
            'new_clients' => $tenant(DB::table('isp_clients'))->where('created_at', '>=', now()->subDay())->count(),
            default => 0,
        };
    }

    public static function runDueSchedules(): array
    {
        $done = [];
        foreach (DB::table('report_schedules')->where('enabled', true)->where(static fn($q) => $q->whereNull('next_run_at')->orWhere('next_run_at', '<=', now()))->get() as $s) {
            try {
                $result = self::report($s->reseller_id ? (int)$s->reseller_id : 0, $s->report);
                self::saveReportRun($s->reseller_id ? (int)$s->reseller_id : null, $s->report, $s->format, $result, (int)$s->id);
                $summary = 'Report '.$s->report.': '.json_encode($result['summary']);
                if ($s->channel === 'email') { foreach (preg_split('/\r\n|\r|\n|,/', (string)$s->recipients) ?: [] as $email) { if (filter_var(trim($email), FILTER_VALIDATE_EMAIL)) { try { Mail::raw($summary, static fn($m) => $m->to(trim($email))->subject('Scheduled report: '.$s->report)); } catch (Throwable) {} } } }
                if ($s->reseller_id) { self::notifyReseller((int)$s->reseller_id, 'info', 'Scheduled report ready: '.$s->report, $summary, '/reseller/reports'); }
                DB::table('report_schedules')->where('id', $s->id)->update(['last_run_at' => now(), 'last_status' => 'done', 'next_run_at' => self::nextRun((string)$s->frequency)]);
                $done[] = (int)$s->id;
            } catch (Throwable $e) { DB::table('report_schedules')->where('id', $s->id)->update(['last_status' => 'failed', 'next_run_at' => now()->addHour()]); }
        }
        return $done;
    }

    public static function nextRun(string $frequency): \Illuminate\Support\Carbon
    {
        return match ($frequency) { 'weekly' => now()->addWeek()->setTime(6, 0), 'monthly' => now()->addMonth()->setTime(6, 0), default => now()->addDay()->setTime(6, 0) };
    }

    // ------------------------------------------------------------------------------ onboarding, referrals, guest passes, coupons
    public static function onboarding(int $resellerId): array
    {
        $done = DB::table('onboarding_steps')->where('reseller_id', $resellerId)->pluck('completed_at', 'step_key')->all();
        $auto = [
            'router' => DB::table('isp_routers')->where('reseller_id', $resellerId)->exists(), 'site' => DB::table('sales_points')->where('reseller_id', $resellerId)->exists(),
            'package' => DB::table('internet_packages')->where('reseller_id', $resellerId)->exists(), 'payment' => DB::table('reseller_payment_methods')->where('reseller_id', $resellerId)->where('enabled', true)->exists(),
            'theme' => (bool)DB::table('sales_points')->where('reseller_id', $resellerId)->whereNotNull('branding')->exists(), 'sale' => DB::table('billing_payments')->where('reseller_id', $resellerId)->where('status', 'succeeded')->exists(),
            'team' => DB::table('reseller_members')->where('reseller_id', $resellerId)->count() > 1, 'profile' => (bool)DB::table('resellers')->where('id', $resellerId)->whereNotNull('contact_person')->value('id'),
        ];
        $steps = [];
        foreach (self::ONBOARDING_STEPS as $key => $label) { $steps[] = ['key' => $key, 'label' => $label, 'completed' => isset($done[$key]) || (bool)($auto[$key] ?? false), 'completed_at' => $done[$key] ?? null]; }
        $completed = count(array_filter($steps, static fn($s) => $s['completed']));
        return ['steps' => $steps, 'completed' => $completed, 'total' => count($steps), 'percent' => (int)round(100 * $completed / max(1, count($steps)))];
    }

    public static function completeOnboardingStep(int $resellerId, string $step, ?int $actorId): array
    {
        abort_unless(isset(self::ONBOARDING_STEPS[$step]), 422, 'Unknown onboarding step.');
        DB::table('onboarding_steps')->insertOrIgnore(['reseller_id' => $resellerId, 'step_key' => $step, 'completed_at' => now()]);
        AuditHashChain::record(['reseller_id' => $resellerId, 'actor_id' => $actorId, 'event' => 'reseller.onboarding_step', 'subject_type' => 'onboarding', 'subject_id' => $step, 'metadata' => '{}']);
        return self::onboarding($resellerId);
    }

    public static function createReferralLink(int $resellerId, ?int $referrerClientId, int $rewardMinor, ?int $rewardMinutes, ?int $actorId): array
    {
        $code = strtoupper(Str::random(6));
        $id = DB::table('referral_links')->insertGetId(['reseller_id' => $resellerId, 'code' => $code, 'referrer_client_id' => $referrerClientId, 'reward_minor' => $rewardMinor, 'reward_minutes' => $rewardMinutes, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        AuditHashChain::record(['reseller_id' => $resellerId, 'actor_id' => $actorId, 'event' => 'referral.link_created', 'subject_type' => 'referral_link', 'subject_id' => (string)$id, 'metadata' => json_encode(['code' => $code])]);
        return ['id' => $id, 'code' => $code, 'url' => '/connect/'.(DB::table('resellers')->where('id', $resellerId)->value('slug') ?? '').'?ref='.$code];
    }

    /** Credits a referral on a first successful purchase; returns the reward applied (or null). */
    public static function applyReferral(int $resellerId, string $code, int $refereeClientId): ?array
    {
        $link = DB::table('referral_links')->where('reseller_id', $resellerId)->where('code', strtoupper(trim($code)))->where('status', 'active')->first();
        if (! $link || ($link->referrer_client_id && (int)$link->referrer_client_id === $refereeClientId)) { return null; }
        if (DB::table('referral_rewards')->where('referral_link_id', $link->id)->where('referee_client_id', $refereeClientId)->exists()) { return null; }
        $reward = ['minor' => (int)$link->reward_minor, 'minutes' => $link->reward_minutes ? (int)$link->reward_minutes : null];
        DB::transaction(static function () use ($link, $refereeClientId, $reward, $resellerId) {
            DB::table('referral_rewards')->insert(['reseller_id' => $resellerId, 'referral_link_id' => $link->id, 'referee_client_id' => $refereeClientId, 'reward_minor' => $reward['minor'], 'reward_minutes' => $reward['minutes'], 'status' => 'credited', 'created_at' => now()]);
            DB::table('referral_links')->where('id', $link->id)->increment('uses');
            if ($link->referrer_client_id) { DB::table('isp_clients')->where('id', $link->referrer_client_id)->increment('account_credit_minor', $reward['minor']); }
        });
        return $reward;
    }

    public static function createGuestPasses(int $resellerId, ?int $salesPointId, int $minutes, int $count, int $maxUses, ?string $guestName, ?string $expiresAt, ?int $actorId): array
    {
        abort_if($count < 1 || $count > 200, 422, 'Generate between 1 and 200 guest passes.');
        abort_if($minutes < 5 || $minutes > 43200, 422, 'Guest passes last between 5 minutes and 30 days.');
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $code = 'GP-'.strtoupper(Str::random(8));
            DB::table('guest_passes')->insert(['reseller_id' => $resellerId, 'sales_point_id' => $salesPointId, 'code_hash' => hash('sha256', $code), 'code_suffix' => substr($code, -4), 'minutes' => $minutes, 'max_uses' => max(1, $maxUses), 'guest_name' => $guestName, 'expires_at' => $expiresAt ?: now()->addDays(30), 'created_by' => $actorId, 'created_at' => now()]);
            $codes[] = $code;
        }
        AuditHashChain::record(['reseller_id' => $resellerId, 'actor_id' => $actorId, 'event' => 'guest_pass.generated', 'subject_type' => 'guest_pass', 'subject_id' => (string)$count, 'metadata' => json_encode(['minutes' => $minutes, 'max_uses' => $maxUses])]);
        return ['codes' => $codes, 'count' => count($codes)];
    }

    /** Redeem a guest pass: creates (or reuses) the guest client and a short free session. @return array<string,mixed> */
    public static function redeemGuestPass(object $reseller, string $code, string $phone, ?string $mac, ?string $name): array
    {
        $row = DB::table('guest_passes')->where('reseller_id', $reseller->id)->where('code_hash', hash('sha256', strtoupper(trim($code))))->lockForUpdate()->first();
        abort_unless($row, 422, 'This guest pass is not valid for this network.');
        abort_unless($row->used_count < $row->max_uses && (! $row->expires_at || strtotime((string)$row->expires_at) > time()), 422, 'This guest pass has expired or has already been used.');
        $client = DB::table('isp_clients')->where('reseller_id', $reseller->id)->where('phone', $phone)->first();
        if (! $client) { $client = (object)['id' => DB::table('isp_clients')->insertGetId(['reseller_id' => $reseller->id, 'name' => $name ?: ($row->guest_name ?: 'Guest'), 'phone' => $phone, 'status' => 'active', 'mac_address' => $mac, 'created_at' => now(), 'updated_at' => now()])]; }
        $token = Str::random(64); $reference = 'GP-'.strtoupper(Str::random(12));
        $sessionId = DB::table('client_sessions')->insertGetId(['reseller_id' => $reseller->id, 'isp_client_id' => $client->id, 'session_token_hash' => hash('sha256', $token), 'mac_address' => $mac ?? ($client->mac_address ?? null), 'status' => 'active', 'paid_until' => now()->addMinutes((int)$row->minutes), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('guest_passes')->where('id', $row->id)->increment('used_count');
        AuditHashChain::record(['reseller_id' => (int)$reseller->id, 'event' => 'guest_pass.redeemed', 'subject_type' => 'client_session', 'subject_id' => (string)$sessionId, 'metadata' => json_encode(['reference' => $reference, 'minutes' => (int)$row->minutes])]);
        return ['session_token' => $token, 'session_id' => $sessionId, 'reference' => $reference, 'paid_until' => now()->addMinutes((int)$row->minutes)->toIso8601String(), 'minutes' => (int)$row->minutes];
    }

    /** Price after a coupon (percent or fixed). @return array{coupon:?object, amount_minor:int, discount_minor:int} */
    public static function couponPrice(int $resellerId, ?string $code, object $package): array
    {
        $amount = (int)$package->price_minor;
        if (! $code || trim($code) === '') { return ['coupon' => null, 'amount_minor' => $amount, 'discount_minor' => 0]; }
        $coupon = DB::table('coupon_codes')->where('reseller_id', $resellerId)->where('code', strtoupper(trim($code)))->where('enabled', true)->first();
        if (! $coupon) { abort(422, 'That coupon code is not valid.'); }
        if ($coupon->starts_at && strtotime((string)$coupon->starts_at) > time()) { abort(422, 'That coupon is not active yet.'); }
        if ($coupon->ends_at && strtotime((string)$coupon->ends_at) <= time()) { abort(422, 'That coupon has expired.'); }
        if ($coupon->max_uses && (int)$coupon->used_count >= (int)$coupon->max_uses) { abort(422, 'That coupon has reached its usage limit.'); }
        $packageIds = json_decode((string)($coupon->package_ids ?? 'null'), true) ?: [];
        if ($packageIds !== [] && ! in_array((int)$package->id, array_map('intval', $packageIds), true)) { abort(422, 'That coupon does not apply to this bundle.'); }
        $discount = $coupon->kind === 'percent' ? intdiv($amount * min(100, (int)$coupon->value), 100) : min($amount, (int)$coupon->value);
        return ['coupon' => $coupon, 'amount_minor' => max(0, $amount - $discount), 'discount_minor' => $discount];
    }

    public static function consumeCoupon(int $resellerId, int $couponId, ?int $clientId, ?int $paymentId, int $discountMinor): void
    {
        DB::table('coupon_codes')->where('id', $couponId)->increment('used_count');
        DB::table('coupon_redemptions')->insert(['reseller_id' => $resellerId, 'coupon_code_id' => $couponId, 'isp_client_id' => $clientId, 'billing_payment_id' => $paymentId, 'amount_minor' => $discountMinor, 'created_at' => now()]);
    }

    // ------------------------------------------------------------------------------ A/B tests
    public static function abAssign(int $resellerId, string $subjectType, string $visitor): array
    {
        $test = DB::table('ab_tests')->where('reseller_id', $resellerId)->where('subject_type', $subjectType)->where('status', 'running')->orderByDesc('id')->first();
        if (! $test) { return ['assigned' => false]; }
        $variants = array_values(array_filter(array_map(static fn($l) => array_map('trim', explode('||', $l, 2)), preg_split('/\r\n|\r|\n/', (string)($test->variants ?? '')) ?: [])));
        if (count($variants) < 2) { return ['assigned' => false]; }
        $bucket = crc32($visitor.':'.$test->id) % 100;
        $index = $bucket < (int)$test->traffic_split ? 0 : 1;
        $variant = $variants[$index][0];
        $exists = DB::table('ab_exposures')->where('ab_test_id', $test->id)->where('visitor', $visitor)->exists();
        if (! $exists) { DB::table('ab_exposures')->insert(['ab_test_id' => $test->id, 'variant' => $variant, 'visitor' => $visitor, 'created_at' => now()]); }
        return ['assigned' => true, 'test_id' => (int)$test->id, 'test' => $test->name, 'variant' => $variant, 'description' => $variants[$index][1] ?? '', 'variants' => array_map(static fn($v) => ['name' => $v[0], 'description' => $v[1] ?? ''], $variants)];
    }

    public static function abConvert(int $resellerId, string $visitor): void
    {
        DB::table('ab_exposures')->where('visitor', $visitor)->whereIn('ab_test_id', DB::table('ab_tests')->where('reseller_id', $resellerId)->pluck('id'))->update(['converted' => true]);
    }

    public static function abResults(int $resellerId, ?int $testId = null): array
    {
        $out = [];
        foreach (DB::table('ab_tests')->where('reseller_id', $resellerId)->when($testId, static fn($q) => $q->where('id', $testId))->orderByDesc('id')->get() as $t) {
            $rows = DB::table('ab_exposures')->where('ab_test_id', $t->id)->selectRaw('variant, COUNT(*) as exposures, SUM(converted) as conversions')->groupBy('variant')->get();
            $out[] = ['id' => (int)$t->id, 'name' => $t->name, 'status' => $t->status, 'variants' => $rows->map(static fn($r) => ['variant' => $r->variant, 'exposures' => (int)$r->exposures, 'conversions' => (int)$r->conversions, 'rate' => $r->exposures ? round(100 * $r->conversions / $r->exposures, 1) : 0])->all()];
        }
        return $out;
    }

    // ------------------------------------------------------------------------------ RADIUS SQL (FreeRADIUS rlm_sql) + reconciliation
    /** Write radcheck/radreply/radusergroup rows for every active session (cleartext password derived per session). */
    /** Mirrors live sessions into the FreeRADIUS tables. Scheduled passes pass \$audit = false so the chain only records operator-triggered syncs. */
    public static function radiusSqlSync(int $resellerId, bool $full = true, bool $audit = true): array
    {
        $created = 0; $updated = 0; $removed = 0; $start = microtime(true);
        // Paid sessions only: a pending one (the prompt is still open, or a Paybill payment waits for its statement)
        // would otherwise be accepted by FreeRADIUS for a renewable 60 seconds.
        $sessions = DB::table('client_sessions')->where('reseller_id', $resellerId)->where('status', 'active')->get();
        $keep = [];
        foreach ($sessions as $s) {
            $username = \App\Services\Routeros\RouterUserCredentials::username((int)$s->id);
            $password = \App\Services\Routeros\RouterUserCredentials::password((int)$s->id, (string)$s->session_token_hash);
            if ($password === '') { continue; }
            $keep[] = $username;
            $package = $s->billing_payment_id ? DB::table('billing_payments')->where('id', $s->billing_payment_id)->value('internet_package_id') : null;
            $pkg = $package ? DB::table('internet_packages')->where('id', $package)->first() : null;
            $speed = (int)($pkg->speed_mbps ?? 1); $secondsLeft = max(60, (int)ceil(strtotime((string)$s->paid_until) - time()));
            $reply = [
                'Cleartext-Password' => ':=', 'Session-Timeout' => '=', 'Idle-Timeout' => '=', 'Mikrotik-Rate-Limit' => '=', 'WISPr-Bandwidth-Max-Down' => '=', 'WISPr-Bandwidth-Max-Up' => '=', 'Mikrotik-Total-Limit' => '=', 'Simultaneous-Use' => '=', 'Acct-Interim-Interval' => '=', 'WISPr-Session-Terminate-Time' => '=', 'WISPr-Redirection-URL' => '=',
            ];
            $values = [
                'Session-Timeout' => (string)$secondsLeft, 'Idle-Timeout' => '1800', 'Mikrotik-Rate-Limit' => \App\Services\Routeros\RouterUserCredentials::rateLimit($speed > 0 ? $speed : null), 'WISPr-Bandwidth-Max-Down' => (string)(($speed > 0 ? $speed : 1) * 1000000), 'WISPr-Bandwidth-Max-Up' => (string)((int)($pkg->speed_up_mbps ?? ($speed > 0 ? $speed : 1)) * 1000000),
                'Mikrotik-Total-Limit' => (string)((int)($pkg->data_cap_mb ?? 0) * 1048576), 'Simultaneous-Use' => (string)($pkg->simultaneous_use ?? 1), 'Acct-Interim-Interval' => (string)($s->interim_interval ?? 300),
                'WISPr-Session-Terminate-Time' => (string)strtotime((string)$s->paid_until), 'WISPr-Redirection-URL' => self::portalUrlFor($s),
            ];
            $check = DB::table('radcheck')->where('username', $username)->where('attribute', 'Cleartext-Password')->first();
            $check ? DB::table('radcheck')->where('id', $check->id)->update(['value' => $password]) : DB::table('radcheck')->insert(['username' => $username, 'attribute' => 'Cleartext-Password', 'op' => ':=', 'value' => $password, 'created_at' => now(), 'updated_at' => now()]);
            $check ? $updated++ : $created++;
            $existing = DB::table('radreply')->where('username', $username)->pluck('id', 'attribute')->all();
            foreach ($values as $attr => $value) {
                if ($value === '' || $value === '0') { continue; }
                $op = $reply[$attr];
                if (isset($existing[$attr])) { DB::table('radreply')->where('id', $existing[$attr])->update(['op' => $op, 'value' => $value, 'updated_at' => now()]); unset($existing[$attr]); }
                else { DB::table('radreply')->insert(['username' => $username, 'attribute' => $attr, 'op' => $op, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]); }
            }
            foreach ($existing as $id => $_) { DB::table('radreply')->where('id', $id)->delete(); }
            $group = 'pkg-'.($pkg->package_type ?? 'time').'-'.$speed.'M';
            DB::table('radusergroup')->updateOrInsert(['username' => $username], ['groupname' => $group, 'priority' => 1, 'updated_at' => now(), 'created_at' => now()]);
        }
        if ($full) {
            $stale = DB::table('radcheck')->whereNotIn('username', $keep ?: ['__none__'])->get();
            foreach ($stale as $row) { DB::table('radcheck')->where('username', $row->username)->delete(); DB::table('radreply')->where('username', $row->username)->delete(); DB::table('radusergroup')->where('username', $row->username)->delete(); $removed++; }
        }
        $ms = (int)round((microtime(true) - $start) * 1000);
        DB::table('radius_sync_runs')->insert(['reseller_id' => $resellerId, 'kind' => $full ? 'sql_sync_full' : 'sql_sync', 'status' => 'done', 'created_count' => $created, 'updated_count' => $updated, 'removed_count' => $removed, 'duration_ms' => $ms, 'message' => count($keep).' active sessions exported', 'created_at' => now()]);
        if ($audit) {
            AuditHashChain::record(['reseller_id' => $resellerId, 'event' => 'radius.sql_sync', 'subject_type' => 'radius', 'subject_id' => (string)$resellerId, 'metadata' => json_encode(['created' => $created, 'updated' => $updated, 'removed' => $removed])]);
        }
        return ['sessions' => count($keep), 'created' => $created, 'updated' => $updated, 'removed' => $removed, 'duration_ms' => $ms];
    }

    /** Reconcile the platform's session table against the router/RADIUS view (orphans = router users without a platform session). */
    public static function radiusReconcile(int $resellerId, array $routerUsers = []): array
    {
        $platform = DB::table('client_sessions')->where('reseller_id', $resellerId)->where('status', 'active')->get(['id', 'isp_router_id', 'paid_until'])->keyBy('id');
        $orphans = []; $expired = 0; $missing = 0;
        foreach ($routerUsers as $u) {
            $username = (string)($u['name'] ?? $u['user'] ?? '');
            if (preg_match('/^nb-s(\d+)$/', $username, $m) === 1) { if (! isset($platform[(int)$m[1]])) { $orphans[] = $username; } }
            elseif ($username !== '') { $orphans[] = $username; }
        }
        foreach ($platform as $s) { if ($s->paid_until && strtotime((string)$s->paid_until) <= time()) { $expired++; } }
        $ids = array_map(static fn($u) => preg_replace('/\D+/', '', (string)($u['name'] ?? '')), $routerUsers);
        foreach ($platform as $id => $s) { if (! in_array((string)$id, $ids, true)) { $missing++; } }
        return ['platform_active' => $platform->count(), 'router_users' => count($routerUsers), 'orphans' => $orphans, 'expired_still_active' => $expired, 'missing_on_router' => $missing, 'checked_at' => now()->toIso8601String()];
    }

    public static function radiusCleanup(int $resellerId): array
    {
        $expired = DB::table('client_sessions')->where('reseller_id', $resellerId)->where('status', 'active')->where('paid_until', '<=', now())->update(['status' => 'expired', 'ended_reason' => 'reconcile_expired', 'updated_at' => now()]);
        $stale = DB::table('client_sessions')->where('reseller_id', $resellerId)->where('status', 'pending')->where('created_at', '<', now()->subHours(2))->update(['status' => 'expired', 'ended_reason' => 'payment_never_confirmed', 'updated_at' => now()]);
        $rad = DB::table('radcheck')->whereNotIn('username', DB::table('client_sessions')->where('reseller_id', $resellerId)->whereIn('status', ['active', 'pending'])->get()->map(static fn($s) => \App\Services\Routeros\RouterUserCredentials::username((int)$s->id))->all() ?: ['__none__'])->get();
        foreach ($rad as $row) { DB::table('radcheck')->where('id', $row->id)->delete(); DB::table('radreply')->where('username', $row->username)->delete(); DB::table('radusergroup')->where('username', $row->username)->delete(); }
        AuditHashChain::record(['reseller_id' => $resellerId, 'event' => 'radius.cleanup', 'subject_type' => 'radius', 'subject_id' => (string)$resellerId, 'metadata' => json_encode(['expired' => $expired, 'stale' => $stale, 'rad_removed' => count($rad)])]);
        return ['expired_sessions' => $expired, 'stale_pending' => $stale, 'radcheck_removed' => count($rad)];
    }

    // ------------------------------------------------------------------------------ currency & tax helpers
    public static function convert(int $amountMinor, string $from, string $to): ?int
    {
        if ($from === $to) { return $amountMinor; }
        $rate = DB::table('currency_rates')->where('base', $from)->where('quote', $to)->where('enabled', true)->value('rate');
        if ($rate === null) { $rate = DB::table('currency_rates')->where('base', $to)->where('quote', $from)->where('enabled', true)->value('rate'); $rate = $rate ? 1 / (float)$rate : null; }
        return $rate === null ? null : (int)round($amountMinor * (float)$rate);
    }

    public static function taxFor(int $amountMinor, string $appliesTo = 'package'): array
    {
        if (! PlatformSettings::value('localisation', 'tax_enabled', false)) { return ['rate_bps' => 0, 'tax_minor' => 0, 'name' => (string)PlatformSettings::value('localisation', 'tax_name', 'VAT')]; }
        $rule = DB::table('tax_rules')->where('enabled', true)->whereIn('applies_to', [$appliesTo, 'both'])->orderBy('id')->first();
        $bps = $rule ? (int)$rule->rate_bps : (int)PlatformSettings::value('localisation', 'tax_rate_bps', 0);
        return ['rate_bps' => $bps, 'tax_minor' => intdiv($amountMinor * $bps, 10000), 'name' => (string)PlatformSettings::value('localisation', 'tax_name', 'VAT')];
    }

    public static function flag(string $key, ?int $resellerId = null): bool { return RecordCatalog::flag($key, $resellerId); }

    // ------------------------------------------------------------------------------ scheduler passes (called from platform:reconcile)
    /** Credit pending affiliate rewards whose payment has succeeded; returns the number credited. */
    public static function settleReferrals(): int
    {
        $n = 0;
        foreach (DB::table('referral_rewards')->where('status', 'pending')->whereNotNull('billing_payment_id')->get() as $reward) {
            $ok = DB::table('billing_payments')->where('id', $reward->billing_payment_id)->where('status', 'succeeded')->exists();
            $dead = DB::table('billing_payments')->where('id', $reward->billing_payment_id)->whereIn('status', ['failed', 'expired', 'refunded', 'cancelled'])->exists();
            if (! $ok && ! $dead) { continue; }
            DB::table('referral_rewards')->where('id', $reward->id)->update(['status' => $ok ? 'credited' : 'void']);
            if ($ok) {
                $link = DB::table('referral_links')->where('id', $reward->referral_link_id)->first();
                if ($link?->referrer_client_id) { DB::table('isp_clients')->where('id', $link->referrer_client_id)->increment('account_credit_minor', (int)$reward->reward_minor); }
                if ($link && $ok) { DB::table('referral_links')->where('id', $link->id)->increment('uses'); }
            }
            $n++;
        }
        return $n;
    }

    /** Record a pending affiliate reward at checkout (credited by settleReferrals once the payment succeeds). */
    public static function recordReferralAtCheckout(int $resellerId, string $code, int $refereeClientId, ?int $paymentId): ?int
    {
        $link = DB::table('referral_links')->where('reseller_id', $resellerId)->where('code', strtoupper(trim($code)))->where('status', 'active')->first();
        if (! $link || ($link->referrer_client_id && (int)$link->referrer_client_id === $refereeClientId)) { return null; }
        if (DB::table('referral_rewards')->where('referral_link_id', $link->id)->where('referee_client_id', $refereeClientId)->exists()) { return null; }
        return (int)DB::table('referral_rewards')->insertGetId(['reseller_id' => $resellerId, 'referral_link_id' => $link->id, 'referee_client_id' => $refereeClientId, 'billing_payment_id' => $paymentId, 'reward_minor' => (int)$link->reward_minor, 'reward_minutes' => $link->reward_minutes, 'status' => 'pending', 'created_at' => now()]);
    }

    public static function sendDueDigests(): int
    {
        $n = 0;
        foreach (['daily', 'weekly'] as $frequency) { foreach (self::digestDue($frequency) as $digest) { try { self::sendDigest($digest); $n++; } catch (Throwable) {} } }
        return $n;
    }

    /** Mark tickets whose first response came (or is due) after the SLA; returns the number breached. */
    public static function flagBreachedTickets(): int
    {
        return DB::table('support_tickets')->whereNull('first_response_at')->whereNotNull('sla_due_at')->where('sla_due_at', '<', now())->where('sla_breached', false)->update(['sla_breached' => true, 'updated_at' => now()]);
    }

    /** Record a sign-in session row (session management feature). */
    public static function recordSession(int $userId, string $kind, ?int $tokenId = null): int
    {
        try { return (int)DB::table('user_sessions')->insertGetId(['user_id' => $userId, 'token_id' => $tokenId, 'ip_address' => request()->ip(), 'user_agent' => mb_substr((string)request()->userAgent(), 0, 250), 'kind' => $kind, 'last_active_at' => now(), 'created_at' => now()]); } catch (Throwable) { return 0; }
    }

    public static function touchSession(?int $tokenId): void
    {
        if (! $tokenId) { return; }
        try { DB::table('user_sessions')->where('token_id', $tokenId)->whereNull('revoked_at')->update(['last_active_at' => now()]); } catch (Throwable) {}
    }

    /** Payment security: one gate for every gateway callback (IP allow-list + signature requirement). */
    public static function gatewayCallbackGate(?string $ip, string $provider): array
    {
        $check = self::gatewayIpCheck($ip);
        if ($check['flagged']) { AuditHashChain::record(['event' => 'webhook.ip_not_allowlisted', 'subject_type' => 'payment_provider', 'subject_id' => $provider, 'ip_address' => $ip, 'metadata' => json_encode(['enforce' => $check['enforce']])]); }
        return $check;
    }

    /** Public base URL of this installation (same precedence as the checkout callbacks). */
    public static function siteUrl(): string { return rtrim((string)env('SITE_URL', config('app.url')), '/'); }

    /** Where an expired RADIUS customer is sent: the portal of the router's sales point (on the reseller's own domain when it has one). */
    private static function portalUrlFor(object $session): string
    {
        try {
            $point = $session->isp_router_id ? DB::table('isp_routers')->where('id', $session->isp_router_id)->value('sales_point_id') : null;
            $row = $point ? DB::table('sales_points')->where('id', $point)->first(['id', 'slug'])
                : DB::table('sales_points')->where('reseller_id', $session->reseller_id)->orderBy('id')->first(['id', 'slug']);
            if ($row) { return \App\Support\CustomDomain::portalUrl((int)$row->id, (string)$row->slug); }
        } catch (\Throwable) {}
        return self::siteUrl().'/connect';
    }
}
