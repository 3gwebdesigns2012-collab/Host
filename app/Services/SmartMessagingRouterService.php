<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\MessagingDispatchLog;
use App\Models\MessagingProvider;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Smart Multi-Provider Router for 29 WhatsApp API Providers & 20 Global SMS Providers.
 *
 * Automatically chooses the optimal activated provider per recipient based on:
 * 1. Active status & valid configured balance (`credit_balance >= cost_per_message && > 0`).
 * 2. Destination country (international vs domestic Kenya / tenant country).
 * 3. Destination mobile network operator / telco (e.g. Safaricom vs Airtel vs Telkom vs Equitel vs MTN vs Vodacom).
 * 4. Provider priority, consecutive failure health score, and cost-per-message tie-breaker.
 * 5. Automatic failover across remaining eligible providers when an API call errors out.
 */
class SmartMessagingRouterService
{
    /** @var array<string, string> Dialing prefix => ISO2 */
    private const DIAL_MAP = [
        '254' => 'KE', '256' => 'UG', '255' => 'TZ', '250' => 'RW', '257' => 'BI',
        '243' => 'CD', '251' => 'ET', '252' => 'SO', '211' => 'SS', '249' => 'SD',
        '27' => 'ZA', '234' => 'NG', '233' => 'GH', '20' => 'EG', '212' => 'MA',
        '260' => 'ZM', '263' => 'ZW', '267' => 'BW', '264' => 'NA', '258' => 'MZ',
        '265' => 'MW', '221' => 'SN', '225' => 'CI', '237' => 'CM', '244' => 'AO',
        '44' => 'GB', '971' => 'AE', '91' => 'IN', '81' => 'JP', '86' => 'CN',
        '49' => 'DE', '33' => 'FR', '39' => 'IT', '34' => 'ES', '61' => 'AU',
        '1' => 'US',
    ];

    /**
     * Normalize phone number and detect destination country + mobile carrier (telco).
     *
     * @return array{normalized:string,country:string,telco:string,is_international:bool}
     */
    public function detectPhoneMetadata(string $rawPhone, string $homeCountry = 'KE'): array
    {
        $digits = preg_replace('/\D+/', '', trim($rawPhone)) ?? '';
        $home = strtoupper($homeCountry ?: 'KE');

        // Convert Kenya local 07xx / 01xx numbers cleanly when home is KE
        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            $homeDial = array_search($home, self::DIAL_MAP, true) ?: '254';
            $digits = $homeDial.substr($digits, 1);
        }

        $country = $home;
        $localDigits = $digits;
        // Match longest prefix first (3 digits, then 2, then 1)
        $prefixes = array_keys(self::DIAL_MAP);
        usort($prefixes, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        foreach ($prefixes as $prefix) {
            if (str_starts_with($digits, $prefix) && strlen($digits) >= strlen($prefix) + 7) {
                $country = self::DIAL_MAP[$prefix];
                $localDigits = substr($digits, strlen($prefix));
                break;
            }
        }

        $telco = $this->detectTelco($country, $localDigits);

        return [
            'normalized' => $digits !== '' ? '+'.$digits : trim($rawPhone),
            'country' => $country,
            'telco' => $telco,
            'is_international' => $country !== $home,
        ];
    }

    protected function detectTelco(string $country, string $local): string
    {
        $p2 = substr($local, 0, 2);
        $p3 = substr($local, 0, 3);

        if ($country === 'KE') {
            // Airtel Kenya: 730-739, 750-756, 762, 780-789, 100-109
            if (in_array($p2, ['73', '78', '10'], true) || in_array($p3, ['750', '751', '752', '753', '754', '755', '756', '762'], true)) {
                return 'airtel';
            }
            // Telkom Kenya: 770-779
            if ($p2 === '77') {
                return 'telkom';
            }
            // Equitel: 763-766
            if (in_array($p3, ['763', '764', '765', '766'], true)) {
                return 'equitel';
            }
            // Faiba JTL: 747
            if ($p3 === '747') {
                return 'faiba';
            }
            // Safaricom: 70x, 71x, 72x, 740-746, 748, 757-759, 768-769, 79x, 11x
            if (in_array($p2, ['70', '71', '72', '74', '79', '11'], true) || in_array($p3, ['757', '758', '759', '768', '769'], true)) {
                return 'safaricom';
            }
        }

        if ($country === 'UG') {
            if (in_array($p2, ['77', '78', '76'], true)) {
                return 'mtn';
            }
            if (in_array($p2, ['70', '75', '74'], true)) {
                return 'airtel';
            }
        }

        if ($country === 'TZ') {
            if (in_array($p2, ['74', '75', '76'], true)) {
                return 'vodacom';
            }
            if (in_array($p2, ['68', '69', '78'], true)) {
                return 'airtel';
            }
            if (in_array($p2, ['65', '67', '71'], true)) {
                return 'tigo';
            }
            if ($p2 === '62') {
                return 'halotel';
            }
        }

        if ($country === 'RW') {
            if (in_array($p2, ['78', '79'], true)) {
                return 'mtn';
            }
            if (in_array($p2, ['72', '73'], true)) {
                return 'airtel';
            }
        }

        if ($country === 'NG') {
            if (in_array($p3, ['803', '806', '703', '706', '810', '813', '814', '816', '903', '906'], true)) {
                return 'mtn';
            }
            if (in_array($p3, ['802', '808', '701', '708', '812', '901', '902', '907'], true)) {
                return 'airtel';
            }
            if (in_array($p3, ['805', '807', '705', '811', '815', '905'], true)) {
                return 'glo';
            }
        }

        if ($country === 'ZA') {
            if (in_array($p2, ['72', '76', '79', '82'], true)) {
                return 'vodacom';
            }
            if (in_array($p2, ['73', '78', '83'], true)) {
                return 'mtn';
            }
            if (in_array($p2, ['74', '84'], true)) {
                return 'cellc';
            }
        }

        return 'unknown';
    }

    /**
     * Evaluate ALL active providers for a channel and return ordered eligible candidates + skipped reasons.
     *
     * @return array{meta:array<string,mixed>,eligible:Collection<int,MessagingProvider>,skipped:list<array{slug:string,name:string,reason:string}>}
     */
    public function evaluateRouting(string $channel, string $phone, ?int $tenantId = null, string $homeCountry = 'KE'): array
    {
        $meta = $this->detectPhoneMetadata($phone, $homeCountry);
        $skipped = [];

        if (! Schema::hasTable('messaging_providers')) {
            return [
                'meta' => $meta,
                'normalized' => $meta['normalized'],
                'country' => $meta['country'],
                'telco' => $meta['telco'],
                'is_international' => $meta['is_international'],
                'selected' => null,
                'eligible' => collect(),
                'skipped' => [],
            ];
        }

        $tid = $tenantId ?? (function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1);

        $all = MessagingProvider::query()
            ->where('channel', $channel)
            ->where(static fn ($q) => $q->where('tenant_id', $tid)->orWhereNull('tenant_id'))
            ->where('is_active', true)
            ->orderByRaw('CASE WHEN tenant_id IS NULL THEN 1 ELSE 0 END')
            ->orderBy('priority')
            ->orderBy('cost_per_message')
            ->get();

        // Deduplicate by slug (tenant override wins over global null row)
        $deduped = $all->unique('slug')->values();
        $eligible = collect();

        foreach ($deduped as $p) {
            if (! $p->hasSufficientBalance()) {
                $skipped[] = ['slug' => $p->slug, 'name' => $p->name, 'reason' => "Insufficient credit balance ({$p->credit_balance} {$p->balance_currency})"];
                continue;
            }
            if (! $p->supportsCountry($meta['country'], $homeCountry)) {
                $skipped[] = ['slug' => $p->slug, 'name' => $p->name, 'reason' => "Does not route to country {$meta['country']}"];
                continue;
            }
            if (! $p->supportsTelco($meta['telco'])) {
                $skipped[] = ['slug' => $p->slug, 'name' => $p->name, 'reason' => "Does not support telco '{$meta['telco']}'"];
                continue;
            }
            $eligible->push($p);
        }

        // Rank by: fewer consecutive failures → lower priority number → exact country/telco specialization bonus → lower cost
        $sorted = $eligible->sortBy(static function (MessagingProvider $p) use ($meta): array {
            $failPenalty = $p->consecutive_failures >= 3 ? 1 : 0;
            $countries = array_map('strtoupper', (array) ($p->supported_countries_json ?? ['*']));
            $exactCountry = (! in_array('*', $countries, true) && in_array($meta['country'], $countries, true)) ? 0 : 1;

            return [$failPenalty, (int) $p->priority, $exactCountry, (float) $p->cost_per_message];
        })->values();

        return [
            'meta' => $meta,
            'normalized' => $meta['normalized'],
            'country' => $meta['country'],
            'telco' => $meta['telco'],
            'is_international' => $meta['is_international'],
            'selected' => $sorted->first(),
            'eligible' => $sorted,
            'skipped' => $skipped,
        ];
    }

    /**
     * Automatically dispatch a WhatsApp or SMS message through the best eligible provider with failover.
     */
    public function send(
        string $channel,
        string $phone,
        string $message,
        string $messageType = 'transactional',
        bool $dryRun = false,
        ?int $tenantId = null
    ): MessagingDispatchLog {
        $activeTenant = function_exists('tenant') ? tenant() : null;
        $homeCountry = ($activeTenant && ! empty($activeTenant->country_code)) ? strtoupper((string) $activeTenant->country_code) : 'KE';
        $eval = $this->evaluateRouting($channel, $phone, $tenantId, $homeCountry);
        $meta = $eval['meta'];
        $tid = $tenantId ?? (function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1);

        if ($eval['eligible']->isEmpty()) {
            return MessagingDispatchLog::query()->create([
                'tenant_id' => $tid,
                'channel' => $channel,
                'recipient_phone' => $meta['normalized'],
                'detected_country' => $meta['country'],
                'detected_telco' => $meta['telco'],
                'message_type' => $messageType,
                'message_body' => $message,
                'status' => 'no_provider',
                'routing_reason' => 'No active provider with sufficient balance supporting '.$meta['country'].'/'.$meta['telco'],
                'failover_chain_json' => $eval['skipped'],
                'sent_by' => auth()->id(),
            ]);
        }

        $chain = [];
        foreach ($eval['eligible'] as $idx => $provider) {
            $reason = "Selected #{$provider->priority} ({$provider->name}) — Balance {$provider->credit_balance} {$provider->balance_currency}, Country {$meta['country']}, Telco {$meta['telco']}"
                .($idx > 0 ? " [failover #{$idx}]" : '');

            if ($dryRun || $provider->plainApiKey() === '') {
                $cost = (float) $provider->cost_per_message;
                if (! $dryRun) {
                    $provider->forceFill([
                        'credit_balance' => max(0, round((float) $provider->credit_balance - $cost, 4)),
                        'sent_count' => (int) $provider->sent_count + 1,
                        'last_used_at' => now(),
                    ])->save();
                }

                return MessagingDispatchLog::query()->create([
                    'tenant_id' => $tid,
                    'provider_id' => $provider->id,
                    'channel' => $channel,
                    'provider_slug' => $provider->slug,
                    'recipient_phone' => $meta['normalized'],
                    'detected_country' => $meta['country'],
                    'detected_telco' => $meta['telco'],
                    'message_type' => $messageType,
                    'message_body' => $message,
                    'status' => 'simulated',
                    'provider_message_id' => 'SIM-'.strtoupper(substr(md5($provider->slug.$meta['normalized'].microtime()), 0, 12)),
                    'http_status' => 200,
                    'cost_charged' => $dryRun ? 0 : $cost,
                    'currency' => $provider->balance_currency,
                    'routing_reason' => $reason.($dryRun ? ' (simulator dry-run)' : ' (API key not yet set — queued/simulated)'),
                    'failover_chain_json' => $chain,
                    'sent_by' => auth()->id(),
                ]);
            }

            $res = $this->httpDispatch($provider, $meta['normalized'], $message);
            if ($res['ok']) {
                $cost = (float) $provider->cost_per_message;
                $provider->forceFill([
                    'credit_balance' => max(0, round((float) $provider->credit_balance - $cost, 4)),
                    'sent_count' => (int) $provider->sent_count + 1,
                    'consecutive_failures' => 0,
                    'last_used_at' => now(),
                    'last_error' => null,
                ])->save();

                return MessagingDispatchLog::query()->create([
                    'tenant_id' => $tid,
                    'provider_id' => $provider->id,
                    'channel' => $channel,
                    'provider_slug' => $provider->slug,
                    'recipient_phone' => $meta['normalized'],
                    'detected_country' => $meta['country'],
                    'detected_telco' => $meta['telco'],
                    'message_type' => $messageType,
                    'message_body' => $message,
                    'status' => 'sent',
                    'provider_message_id' => $res['message_id'],
                    'http_status' => $res['http_status'],
                    'cost_charged' => $cost,
                    'currency' => $provider->balance_currency,
                    'routing_reason' => $reason,
                    'failover_chain_json' => $chain,
                    'sent_by' => auth()->id(),
                ]);
            }

            $provider->forceFill([
                'failed_count' => (int) $provider->failed_count + 1,
                'consecutive_failures' => (int) $provider->consecutive_failures + 1,
                'last_error' => mb_substr((string) ($res['error'] ?? 'HTTP error'), 0, 290),
            ])->save();
            $chain[] = ['slug' => $provider->slug, 'error' => $res['error'], 'http_status' => $res['http_status']];
        }

        return MessagingDispatchLog::query()->create([
            'tenant_id' => $tid,
            'channel' => $channel,
            'recipient_phone' => $meta['normalized'],
            'detected_country' => $meta['country'],
            'detected_telco' => $meta['telco'],
            'message_type' => $messageType,
            'message_body' => $message,
            'status' => 'failed',
            'routing_reason' => 'All '.count($chain).' eligible provider(s) failed during failover.',
            'failover_chain_json' => $chain,
            'error_message' => $chain[count($chain) - 1]['error'] ?? 'Dispatch failed',
            'sent_by' => auth()->id(),
        ]);
    }

    /**
     * Generic adapter covering Meta Cloud, Basic-auth (Twilio/Plivo/ClickSend), Header-key, Query-key & Bearer APIs.
     *
     * @return array{ok:bool,message_id:?string,http_status:int,error:?string}
     */
    protected function httpDispatch(MessagingProvider $p, string $to, string $message): array
    {
        $url = trim((string) $p->api_base_url);
        if ($url === '') {
            return ['ok' => false, 'message_id' => null, 'http_status' => 0, 'error' => 'Missing API base URL'];
        }
        if (! \App\Support\SsrfGuard::isSafeExternalUrl($url, false, ! app()->runningUnitTests())) {
            return ['ok' => false, 'message_id' => null, 'http_status' => 0, 'error' => 'Blocked unsafe outbound provider URL (HTTPS public endpoint required)'];
        }
        $key = $p->plainApiKey();
        $secret = $p->plainApiSecret();
        $toDigits = ltrim($to, '+');

        try {
            $req = Http::timeout(12);
            if ($p->auth_type === 'basic') {
                $req = $req->withBasicAuth($p->account_sid ?: $key, $secret ?: $key);
            } elseif ($p->auth_type === 'header') {
                $req = $req->withHeaders(['apiKey' => $key, 'X-API-Key' => $key, 'D360-API-KEY' => $key, 'Authorization' => 'App '.$key]);
            } else {
                $req = $req->withToken($key);
            }

            if ($p->slug === 'meta_cloud') {
                $endpoint = rtrim($url, '/').'/'.($p->sender_id ?: 'me').'/messages';
                $resp = $req->post($endpoint, [
                    'messaging_product' => 'whatsapp',
                    'to' => $toDigits,
                    'type' => 'text',
                    'text' => ['body' => $message],
                ]);
            } elseif ($p->slug === 'twilio_wa') {
                $endpoint = rtrim($url, '/').'/Accounts/'.($p->account_sid ?: 'AC').'/Messages.json';
                $resp = $req->asForm()->post($endpoint, [
                    'From' => 'whatsapp:'.$p->sender_id,
                    'To' => 'whatsapp:'.$to,
                    'Body' => $message,
                ]);
            } else {
                $payload = [
                    'to' => $to,
                    'recipient' => $toDigits,
                    'mobile' => $toDigits,
                    'from' => $p->sender_id,
                    'sender_id' => $p->sender_id,
                    'shortcode' => $p->sender_id,
                    'message' => $message,
                    'text' => $message,
                    'body' => $message,
                ];
                if ($p->auth_type === 'query') {
                    $payload['apikey'] = $key;
                    $payload['token'] = $key;
                }
                $resp = $req->post($url, $payload);
            }

            $json = $resp->json() ?? [];
            $msgId = (string) ($json['messages'][0]['id'] ?? $json['sid'] ?? $json['message_id'] ?? $json['id'] ?? $json['data']['id'] ?? '');

            return [
                'ok' => $resp->successful(),
                'message_id' => $msgId !== '' ? $msgId : null,
                'http_status' => $resp->status(),
                'error' => $resp->successful() ? null : ('HTTP '.$resp->status().': '.mb_substr($resp->body(), 0, 180)),
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'message_id' => null, 'http_status' => 0, 'error' => $e->getMessage()];
        }
    }
}
