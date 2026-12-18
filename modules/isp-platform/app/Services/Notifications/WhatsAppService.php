<?php
namespace App\Services\Notifications;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * WhatsApp Business messages for a reseller. Two providers: `whatsapp_meta` (Meta Cloud API, per-message HTTP call,
 * approved template required for business-initiated messages outside the 24h window) and `whatsapp_africastalking`
 * (chat.africastalking.com). Credentials live in `sms_provider_settings` under the `whatsapp:reseller:{id}` /
 * `whatsapp:platform` scopes (never returned in full), every attempt is written to the `sms_logs` ledger.
 */
final class WhatsAppService
{
    public const PROVIDERS = ['whatsapp_meta', 'whatsapp_africastalking'];
    private const META_ENDPOINT = 'https://graph.facebook.com/v21.0/';
    private const AT_ENDPOINT = 'https://chat.africastalking.com/whatsapp/message/send';

    public function settings(int $resellerId, bool $platform = false): array
    {
        $row = $this->row($resellerId, $platform, $source);
        $credentials = $this->credentials($row);
        return [
            'provider' => $row?->provider ?? null,
            'source' => $source, 'enabled' => (bool)($row?->enabled ?? false), 'is_active' => (bool)($row?->is_active ?? false),
            'configured' => $row !== null && ($row->provider === 'whatsapp_meta' ? !empty($credentials['access_token']) && !empty($credentials['phone_number_id']) : !empty($credentials['api_key'])),
            'username_set' => !empty($credentials['username']), 'wa_number' => $credentials['wa_number'] ?? null,
            'template_name' => $credentials['template_name'] ?? null, 'template_language' => $credentials['template_language'] ?? 'en_US',
            'template_params' => $credentials['template_params'] ?? 'name,package,amount',
            'updated_at' => $row?->updated_at ? (string)$row->updated_at : null,
        ];
    }

    /** @param array<string,mixed> $patch */
    public function save(int $resellerId, array $patch, ?int $updatedBy, bool $platform = false): array
    {
        $scope = $platform ? 'whatsapp:platform' : 'whatsapp:reseller:'.$resellerId;
        $provider = (string)($patch['provider'] ?? '');
        if ($provider === '') {
            // Partial patch (e.g. only is_active): keep the provider that is already stored for this scope.
            $existing = DB::table('sms_provider_settings')->where('scope_key', $scope)->orderByDesc('is_active')->orderByDesc('updated_at')->first();
            $provider = (string)($existing?->provider ?? '');
        }
        if (! in_array($provider, self::PROVIDERS, true)) { throw new RuntimeException('Choose a WhatsApp provider (whatsapp_meta or whatsapp_africastalking).', 422); }
        $row = DB::table('sms_provider_settings')->where('scope_key', $scope)->where('provider', $provider)->first();
        $credentials = $row?->credentials_encrypted ? $this->credentials($row) : [];
        $stringKeys = ['access_token', 'phone_number_id', 'template_name', 'template_language', 'template_params', 'api_key', 'username', 'wa_number'];
        foreach ($stringKeys as $key) {
            if (array_key_exists($key, $patch) && $patch[$key] !== null) {
                $value = trim((string)$patch[$key]);
                if ($value !== '') { $credentials[$key] = $value; }
                elseif (in_array($key, ['template_name'], true)) { unset($credentials[$key]); }
            }
        }
        if (($credentials['template_language'] ?? '') === '') { $credentials['template_language'] = 'en_US'; }
        if (($credentials['template_params'] ?? '') === '') { $credentials['template_params'] = 'name,package,amount'; }
        $enabled = array_key_exists('enabled', $patch) ? (bool)$patch['enabled'] : (bool)($row?->enabled ?? false);
        $isActive = array_key_exists('is_active', $patch) ? (bool)$patch['is_active'] : (bool)($row?->is_active ?? false);
        $now = now();
        if ($row) {
            DB::table('sms_provider_settings')->where('id', $row->id)->update(['credentials_encrypted' => Crypt::encryptString(json_encode($credentials, JSON_UNESCAPED_SLASHES)), 'enabled' => $enabled, 'is_active' => $isActive, 'updated_by' => $updatedBy, 'updated_at' => $now]);
        } else {
            DB::table('sms_provider_settings')->insert(['scope_key' => $scope, 'provider' => $provider, 'credentials_encrypted' => Crypt::encryptString(json_encode($credentials, JSON_UNESCAPED_SLASHES)), 'enabled' => $enabled, 'is_active' => $isActive, 'updated_by' => $updatedBy, 'created_at' => $now, 'updated_at' => $now]);
        }
        // Only one WhatsApp provider may be active per scope.
        if ($isActive) { DB::table('sms_provider_settings')->where('scope_key', $scope)->where('provider', '!=', $provider)->update(['is_active' => false, 'updated_at' => $now]); }
        return $this->settings($resellerId, $platform);
    }

    public function test(int $resellerId, string $to): array
    {
        $to = $this->msisdn($to);
        if ($to === null) { throw new RuntimeException('Use a valid Kenyan mobile number.', 422); }
        return $this->send($resellerId, [$to], 'RemitOva test: your WhatsApp channel is working.', [], 'whatsapp_test');
    }

    /**
     * Sends one text (or Meta template) message per recipient. Never throws for provider errors — the result reports them.
     * @param string[] $recipients @return array{accepted:bool,sent:int,failed:int,provider:?string,results:array<int,array{to:string,status:string,detail:mixed}>}
     */
    public function send(int $resellerId, array $recipients, string $message, array $vars = [], ?string $campaign = null): array
    {
        $recipients = array_values(array_filter(array_map([$this, 'msisdn'], $recipients)));
        if ($recipients === []) { return ['accepted' => false, 'sent' => 0, 'failed' => 0, 'provider' => null, 'results' => [], 'error' => 'No valid recipient numbers.']; }
        $row = $this->row($resellerId, false, $source);
        if (! $row || ! $row->enabled || ! $row->is_active) { return ['accepted' => false, 'sent' => 0, 'failed' => 0, 'provider' => $row?->provider, 'results' => [], 'error' => 'WhatsApp is not enabled or no provider is active.']; }
        $credentials = $this->credentials($row);
        $results = []; $sent = 0; $failed = 0;
        foreach ($recipients as $to) {
            try {
                [$ok, $detail] = $row->provider === 'whatsapp_meta' ? $this->sendMeta($credentials, $to, $message, $vars) : $this->sendAfricasTalking($credentials, $to, $message);
            } catch (\Throwable $e) {
                $ok = false; $detail = $e->getMessage();
            }
            $status = $ok ? 'sent' : 'failed';
            if ($ok) { $sent++; } else { $failed++; }
            $results[] = ['to' => $to, 'status' => $status, 'detail' => $detail];
            DB::table('sms_logs')->insert(['reseller_id' => $resellerId, 'provider' => (string)$row->provider, 'recipient' => $to, 'message' => $message, 'campaign' => $campaign, 'status' => $status, 'type' => 'whatsapp', 'provider_response' => json_encode($detail), 'created_at' => now(), 'updated_at' => now()]);
        }
        return ['accepted' => $failed === 0, 'sent' => $sent, 'failed' => $failed, 'provider' => (string)$row->provider, 'results' => $results, 'source' => $source];
    }

    /** @return array{0:bool,1:mixed} */
    private function sendMeta(array $credentials, string $to, string $message, array $vars): array
    {
        $token = (string)($credentials['access_token'] ?? ''); $phoneId = (string)($credentials['phone_number_id'] ?? '');
        if ($token === '' || $phoneId === '') { throw new RuntimeException('Meta WhatsApp credentials are incomplete (access token + phone number ID).'); }
        $payload = ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $to];
        if (!empty($credentials['template_name'])) {
            $params = [];
            foreach (array_filter(array_map('trim', explode(',', (string)($credentials['template_params'] ?? '')))) as $name) {
                $params[] = ['type' => 'text', 'text' => (string)($vars[$name] ?? '')];
            }
            $payload['type'] = 'template';
            $payload['template'] = ['name' => (string)$credentials['template_name'], 'language' => ['code' => (string)($credentials['template_language'] ?? 'en_US')], 'components' => [['type' => 'body', 'parameters' => $params]]];
        } else {
            $payload['type'] = 'text';
            $payload['text'] = ['body' => $message, 'preview_url' => false];
        }
        $response = Http::withToken($token)->acceptJson()->timeout(20)->post(self::META_ENDPOINT.$phoneId.'/messages', $payload);
        $data = $response->json();
        $ok = $response->successful() && !isset($data['error']);
        return [$ok, $ok ? ($data['messages'][0]['id'] ?? $data) : ($data['error']['message'] ?? $response->body())];
    }

    /** @return array{0:bool,1:mixed} */
    private function sendAfricasTalking(array $credentials, string $to, string $message): array
    {
        $apiKey = (string)($credentials['api_key'] ?? ''); $username = (string)($credentials['username'] ?? ''); $waNumber = (string)($credentials['wa_number'] ?? '');
        if ($apiKey === '' || $username === '' || $waNumber === '') { throw new RuntimeException('Africa\'s Talking WhatsApp credentials are incomplete (api key, username, WhatsApp number).'); }
        $response = Http::withHeaders(['apiKey' => $apiKey])->acceptJson()->timeout(20)->post(self::AT_ENDPOINT, ['username' => $username, 'waNumber' => $waNumber, 'phoneNumber' => $to, 'body' => ['text' => $message]]);
        $data = $response->json();
        return [$response->successful(), $response->successful() ? $data : ($data['message'] ?? $response->body())];
    }

    private function row(int $resellerId, bool $platform, ?string &$source): ?object
    {
        if (! $platform) {
            $row = DB::table('sms_provider_settings')->where('scope_key', 'whatsapp:reseller:'.$resellerId)->where('enabled', true)->where('is_active', true)->orderBy('updated_at')->first();
            if ($row) { $source = 'reseller'; return $row; }
        }
        $source = 'platform';
        return DB::table('sms_provider_settings')->where('scope_key', 'whatsapp:platform')->where('enabled', true)->where('is_active', true)->orderBy('updated_at')->first();
    }

    /** @return array<string,string> */
    private function credentials(?object $row): array
    {
        if (! $row?->credentials_encrypted) { return []; }
        $decoded = json_decode(Crypt::decryptString((string)$row->credentials_encrypted), true);
        return is_array($decoded) ? array_map(static fn($v) => is_scalar($v) ? (string)$v : '', $decoded) : [];
    }

    /** Kenyan MSISDN in 254… international form, or null when it is not a mobile number. */
    public function msisdn(string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (str_starts_with($digits, '00254')) { $digits = substr($digits, 2); }
        if (str_starts_with($digits, '254')) { $digits = '254'.substr($digits, 3); }
        elseif (str_starts_with($digits, '0')) { $digits = '254'.substr($digits, 1); }
        elseif (strlen($digits) === 9) { $digits = '254'.$digits; }
        return preg_match('/^254[17]\d{8}$/', $digits) ? $digits : null;
    }
}
