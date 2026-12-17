<?php

namespace App\Services\Extension;

use App\Services\Notifications\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Multi-channel notification routing (AP.238): each event can fire on any channel mix to an audience, with quiet
 * hours during which only urgent events (router down, security) still send. Rules are plain rows on
 * notification_rules_ext; delivery itself goes through the existing Notifier (SMS / WhatsApp templates).
 */
final class NotificationRouter
{
    public const URGENT_EVENTS = ['router.down', 'router_up', 'security.alert', 'security.login', 'payment.reversed', 'emergency.stop'];

    /**
     * @param string[] $recipients MSISDNs
     * @return array{event:string, sent:bool, reason:string, channels:array, quiet_hours:bool, rule:string}
     */
    public static function route(int $resellerId, string $event, array $vars, array $recipients, string $body = ''): array
    {
        $out = ['event' => $event, 'sent' => false, 'reason' => '', 'channels' => [], 'quiet_hours' => false, 'rule' => 'default'];
        $rule = null;
        try {
            if (Schema::hasTable('notification_rules_ext')) {
                $rule = DB::table('notification_rules_ext')->where('reseller_id', $resellerId)->whereNull('deleted_at')->where('event', $event)->where('enabled', true)->orderByDesc('id')->first();
            }
        } catch (Throwable) { $rule = null; }
        $urgent = in_array($event, self::URGENT_EVENTS, true) || str_starts_with($event, 'router.') || str_starts_with($event, 'security.');
        if ($rule) {
            $out['rule'] = 'rule#'.$rule->id;
            $channels = array_filter(array_map('trim', explode(',', (string) $rule->channels)));
            $out['channels'] = array_values($channels);
            if (! in_array('sms', $channels, true) && ! in_array('whatsapp', $channels, true) && ! in_array('portal', $channels, true)) { $out['reason'] = 'no_reseller_channel_in_rule'; return $out; }
            if ($rule->quiet_from && $rule->quiet_to && self::inQuietHours((string) $rule->quiet_from, (string) $rule->quiet_to) && ! $urgent) { $out['quiet_hours'] = true; $out['reason'] = 'quiet_hours'; return $out; }
            if ($rule->audience === 'none') { $out['reason'] = 'audience_none'; return $out; }
            if ($rule->audience === 'custom' && $rule->audience_value) { $recipients = array_values(array_filter(array_map('trim', explode(',', (string) $rule->audience_value)))); }
        } elseif ($recipients === []) { $out['reason'] = 'no_recipients'; return $out; }
        if ($recipients === []) { $out['reason'] = 'no_recipients'; return $out; }
        try {
            $result = app(Notifier::class)->send($resellerId, $event, $vars, $recipients, $event, $body !== '' ? $body : null);
            $out['sent'] = ($result['status'] ?? '') === 'sent' || ! empty($result['channels']['sms']['status']) && $result['channels']['sms']['status'] === 'sent';
            $out['reason'] = $out['sent'] ? '' : (string) ($result['reason'] ?? ($result['status'] ?? 'not_sent'));
            $out['channels'] = array_keys((array) ($result['channels'] ?? [])) ?: $out['channels'];
        } catch (Throwable $e) { $out['reason'] = 'notifier_error:'.class_basename($e); }
        return $out;
    }

    public static function inQuietHours(string $from, string $to, ?string $now = null): bool
    {
        $now = $now ?? now()->format('H:i');
        if ($from === '' || $to === '' || $from === $to) { return false; }
        return $from < $to ? ($now >= $from && $now < $to) : ($now >= $from || $now < $to);
    }
}
