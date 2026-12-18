<?php
namespace App\Services\Notifications;

use App\Services\Billing\InvoiceService;
use App\Services\Sms\ResellerSmsSender;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Resolves a templated event for a reseller and delivers it over the channels that are enabled:
 * SMS through the reseller's SMS provider (ResellerSmsSender) and WhatsApp through WhatsAppService.
 * Each attempt is logged in `sms_logs` with the event as campaign; this method never throws for delivery problems.
 */
final class Notifier
{
    public function __construct(private readonly ResellerSmsSender $sms, private readonly WhatsAppService $whatsapp, private readonly InvoiceService $billing) {}

    /** Merged template (reseller override or catalog default). @return array{event:string,label:string,enabled:bool,sms_body:string,whatsapp_body:string,customized:bool,variables:string[]} */
    public function template(int $resellerId, string $event, ?string $defaultBody = null): array
    {
        $row = DB::table('notification_templates')->where('reseller_id', $resellerId)->where('event', $event)->first();
        // Priority: reseller override → platform trigger wording (admin) → built-in catalogue.
        $fallback = $defaultBody !== null && $defaultBody !== '' ? $defaultBody : TemplateCatalog::defaultSms($event);
        $sms = $row && $row->sms_body !== null && $row->sms_body !== '' ? (string)$row->sms_body : $fallback;
        $whatsapp = $row && $row->whatsapp_body !== null && $row->whatsapp_body !== '' ? (string)$row->whatsapp_body : $sms;
        return [
            'event' => $event, 'label' => TemplateCatalog::label($event), 'enabled' => $row ? (bool)$row->enabled : true,
            'sms_body' => $sms, 'whatsapp_body' => $whatsapp, 'customized' => $row !== null,
            'variables' => TemplateCatalog::variables($event), 'updated_at' => $row?->updated_at ? (string)$row->updated_at : null,
        ];
    }

    /** Business-wide placeholders shared by every event. @return array<string,string> */
    public function baseVars(int $resellerId): array
    {
        $settings = $this->billing->settings($resellerId);
        return ['business' => (string)($settings['business_name'] ?? 'RemitOva'), 'support_phone' => (string)($settings['support_phone'] ?? ''), 'portal_url' => \App\Support\CustomDomain::portalUrl(null, (string)(DB::table('resellers')->where('id', $resellerId)->value('slug') ?? ''), '', $resellerId)];
    }

    /**
     * @param string[] $recipients @return array{event:string,recipients:int,channels:array<string,mixed>,status:string}
     */
    public function send(int $resellerId, string $event, array $vars, array $recipients, ?string $campaign = null, ?string $defaultBody = null): array
    {
        $recipients = array_values(array_unique(array_filter(array_map([$this, 'msisdn'], $recipients))));
        $template = $this->template($resellerId, $event, $defaultBody);
        $out = ['event' => $event, 'recipients' => count($recipients), 'channels' => [], 'status' => 'skipped'];
        if ($recipients === []) { $out['reason'] = 'no_valid_recipients'; return $out; }
        if (! $template['enabled']) { $out['reason'] = 'template_disabled'; return $out; }
        $vars = array_merge($this->baseVars($resellerId), $vars);
        $any = false;
        if ($template['sms_body'] !== '') {
            if (! $this->smsConfigured($resellerId)) { $out['channels']['sms'] = ['status' => 'skipped', 'reason' => 'no_sms_provider']; }
            else {
            $any = true;
            try {
                $result = $this->sms->send($resellerId, $recipients, TemplateCatalog::render($template['sms_body'], $vars), $campaign ?? $event);
                $out['channels']['sms'] = ['status' => 'sent', 'provider' => $result['provider'], 'sms_log_id' => $result['sms_log_id']];
            } catch (Throwable $e) {
                $out['channels']['sms'] = ['status' => 'failed', 'message' => $e->getMessage()];
            }
            }
        }
        if ($template['whatsapp_body'] !== '') {
            $any = true;
            $result = $this->whatsapp->send($resellerId, $recipients, TemplateCatalog::render($template['whatsapp_body'], $vars), $vars, $campaign ?? $event);
            if (isset($result['error'])) { $out['channels']['whatsapp'] = ['status' => 'skipped', 'message' => $result['error']]; }
            else { $out['channels']['whatsapp'] = ['status' => $result['accepted'] ? 'sent' : 'failed', 'provider' => $result['provider'], 'sent' => $result['sent'], 'failed' => $result['failed'], 'source' => $result['source']]; }
        }
        $statuses = array_map(static fn($c) => $c['status'], $out['channels']);
        $out['status'] = ! $any ? 'skipped' : (in_array('sent', $statuses, true) ? 'sent' : (in_array('failed', $statuses, true) ? 'failed' : 'skipped'));
        return $out;
    }

    /** Kenyan MSISDN in 254… form or null. */
    public function msisdn(string $raw): ?string { return $this->whatsapp->msisdn($raw); }

    /** Whether the reseller (or the platform) has an active SMS sender — same lookup as ResellerSmsSender. */
    public function smsConfigured(int $resellerId): bool
    {
        $query = DB::table('sms_provider_settings')->where('enabled', true)->where('is_active', true)->whereIn('provider', ['vertext', 'africas_talking']);
        return (clone $query)->where('scope_key', 'reseller:'.$resellerId)->exists() || (clone $query)->where('scope_key', 'platform')->exists();
    }
}
