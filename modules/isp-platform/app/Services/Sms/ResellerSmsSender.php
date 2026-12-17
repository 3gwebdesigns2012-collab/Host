<?php
namespace App\Services\Sms;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Sends SMS on a reseller's behalf through its active provider, or a randomly selected active
 * platform provider when the reseller has not configured its own sender, and reports the ledger row.
 */
final class ResellerSmsSender
{
    public function __construct(
        private readonly VertextService $vertext,
        private readonly AfricasTalkingService $africasTalking,
        private readonly PlatformSmsProviderSelector $platformSenders,
    ) {}

    /** @param string[] $recipients @return array{provider:string,sms_log_id:?int,result:mixed} */
    public function send(int $resellerId, array $recipients, string $message, string $campaign): array
    {
        $recipients = array_values(array_filter(array_map('strval', $recipients), static fn($r) => $r !== ''));
        if ($recipients === []) { throw new RuntimeException('No recipient numbers were given.'); }
        // Opt-out registry (master feature set): numbers that replied STOP are never written to again.
        $recipients = array_values(array_diff($recipients, self::optedOut($resellerId)));
        if ($recipients === []) { throw new RuntimeException('Every recipient has opted out of SMS.'); }

        $primary = DB::table('sms_provider_settings')->where('scope_key', 'reseller:'.$resellerId)->where('enabled', true)->where('is_active', true)->first();
        if (! $primary) { $primary = $this->platformSenders->randomActivePlatformSender(); }
        if (! $primary) { throw new RuntimeException('No active SMS provider is configured.'); }

        // Fallback chain (master feature set): providers to try, in order, when the previous one fails.
        $providers = [(string)$primary->provider];
        try {
            $chain = DB::table('sms_fallback_chain')->where('reseller_id', $resellerId)->where('enabled', true)->orderBy('position')->pluck('provider')->all();
            foreach ($chain as $p) { if (! in_array($p, $providers, true)) { $providers[] = (string)$p; } }
        } catch (\Throwable) { /* table not migrated yet: single provider */ }

        $senderId = null;
        try { $senderId = DB::table('sms_sender_ids')->where('reseller_id', $resellerId)->where('status', 'approved')->orderByDesc('is_default')->orderBy('id')->value('sender_id'); } catch (\Throwable) { $senderId = null; }

        $lastError = null;
        foreach ($providers as $provider) {
            try {
                $setting = $provider === (string)$primary->provider ? $primary : (DB::table('sms_provider_settings')->where('scope_key', 'reseller:'.$resellerId)->where('provider', $provider)->where('enabled', true)->first()
                    ?? DB::table('sms_provider_settings')->where('scope_key', 'platform')->where('provider', $provider)->where('enabled', true)->first());
                if (! $setting) { continue; }
                $credentials = $setting->credentials_encrypted ? (json_decode(Crypt::decryptString((string)$setting->credentials_encrypted), true) ?: []) : [];
                if ($senderId !== null && $provider !== 'vertext') { $credentials['sender_id'] = $senderId; }
                if ($provider === 'vertext') {
                    $key = (string)($credentials['api_key'] ?? '');
                    $result = count($recipients) === 1
                        ? $this->vertext->send($recipients[0], $message, 'single', $resellerId, $key)
                        : $this->vertext->bulk($recipients, $message, $campaign, $resellerId, $key);
                } else {
                    $result = $this->africasTalking->send($credentials, $recipients, $message, $campaign, $resellerId);
                }
                $logId = DB::table('sms_logs')->where('reseller_id', $resellerId)->where('recipient', $recipients[0])->orderByDesc('id')->value('id');
                return ['provider' => $provider, 'sms_log_id' => $logId === null ? null : (int)$logId, 'result' => $result, 'sender_id' => $senderId, 'fallback_used' => $provider !== (string)$primary->provider];
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                try { DB::table('sms_delivery_retries')->insert(['reseller_id' => $resellerId, 'phone' => $recipients[0], 'provider' => $provider, 'attempt' => 1, 'status' => 'failed', 'last_error' => mb_substr($lastError, 0, 190), 'next_attempt_at' => now()->addMinutes(15)]); } catch (\Throwable) { /* optional */ }
            }
        }
        throw new RuntimeException('SMS delivery failed on every provider: '.(string)$lastError);
    }

    /** @return string[] */
    private static function optedOut(int $resellerId): array
    {
        try { return DB::table('sms_opt_outs')->where('reseller_id', $resellerId)->whereIn('channel', ['sms', 'both'])->pluck('phone')->map(static fn($p) => (string)$p)->all(); } catch (\Throwable) { return []; }
    }
}
