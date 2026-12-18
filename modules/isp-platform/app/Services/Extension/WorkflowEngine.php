<?php

namespace App\Services\Extension;

use App\Services\Notifications\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Reseller workflow engine (AP.226): "when <trigger> and <condition> then <actions>", once per event.
 * Triggers are the events the platform already emits (payment.succeeded, session.started, client.new,
 * ticket.opened, router.down, day.takings). Conditions compare a payload field with a value. Actions are
 * notify (SMS/WhatsApp through the router), tag (client tag), note (activity entry), coupon (grant a coupon code).
 */
final class WorkflowEngine
{
    /** @return array{fired:int, runs:array<int, array{workflow:string, actions:array, ok:bool}>} */
    public static function fire(int $resellerId, string $trigger, array $payload = []): array
    {
        $out = ['fired' => 0, 'runs' => []];
        try {
            if (! Schema::hasTable('reseller_workflows')) { return $out; }
            $flows = DB::table('reseller_workflows')->where('reseller_id', $resellerId)->whereNull('deleted_at')->where('enabled', true)->where('trigger', $trigger)->orderBy('id')->get();
            foreach ($flows as $flow) {
                if (! self::conditionPasses((string) $flow->condition, $payload)) { continue; }
                $actions = json_decode((string) $flow->actions, true) ?: [];
                $results = []; $ok = true;
                foreach (is_array($actions) ? $actions : [] as $action) {
                    $r = self::runAction($resellerId, $flow, is_array($action) ? $action : ['type' => (string) $action], $payload);
                    $results[] = $r; if (! ($r['ok'] ?? false)) { $ok = false; break; }
                }
                DB::table('reseller_workflows')->where('id', $flow->id)->increment('runs');
                self::activity($resellerId, 'workflow.run', 'reseller_workflow', (int) $flow->id, ['trigger' => $trigger, 'actions' => count($results), 'ok' => $ok]);
                $out['fired']++; $out['runs'][] = ['workflow' => (string) $flow->name, 'actions' => $results, 'ok' => $ok];
            }
        } catch (Throwable $e) { Log::warning('workflow engine: '.$e->getMessage()); }
        return $out;
    }

    /** Condition syntax: "" (always), "field=value", "field!=value", "field>12", "field<12", "a=1;b=2" (all). */
    public static function conditionPasses(string $condition, array $payload): bool
    {
        $condition = trim($condition);
        if ($condition === '') { return true; }
        foreach (preg_split('/[;,]+/', $condition) ?: [] as $clause) {
            $clause = trim($clause); if ($clause === '') { continue; }
            if (preg_match('/^([a-zA-Z0-9_.]+)\s*(>=|<=|!=|=|>|<)\s*(.*)$/', $clause, $m) !== 1) { return false; }
            $actual = data_get($payload, $m[1]); $value = trim($m[3]);
            $numeric = is_numeric($actual) && is_numeric($value);
            $pass = match ($m[2]) {
                '=' => $numeric ? (float) $actual === (float) $value : (string) $actual === $value,
                '!=' => $numeric ? (float) $actual !== (float) $value : (string) $actual !== $value,
                '>' => $numeric && (float) $actual > (float) $value,
                '<' => $numeric && (float) $actual < (float) $value,
                '>=' => $numeric && (float) $actual >= (float) $value,
                '<=' => $numeric && (float) $actual <= (float) $value,
                default => false,
            };
            if (! $pass) { return false; }
        }
        return true;
    }

    private static function runAction(int $resellerId, object $flow, array $action, array $payload): array
    {
        $type = (string) ($action['type'] ?? $action['action'] ?? 'note');
        $vars = array_merge(TemplateRenderer::baseVars($resellerId), $payload);
        try {
            switch ($type) {
                case 'notify':
                case 'sms':
                    $to = (string) ($action['to'] ?? $payload['phone'] ?? '');
                    $recipients = $to === 'owner' ? self::ownerPhones($resellerId) : array_filter(array_map('trim', explode(',', $to)));
                    $body = TemplateRenderer::render((string) ($action['body'] ?? $action['message'] ?? ''), $vars);
                    $r = NotificationRouter::route($resellerId, 'workflow.'.$flow->name, $vars, array_values($recipients), $body['body']);
                    return ['type' => 'notify', 'ok' => $r['sent'] || $r['reason'] !== '', 'detail' => $r, 'missing_fields' => $body['missing']];
                case 'tag':
                    $phone = (string) ($payload['phone'] ?? $action['phone'] ?? '');
                    if ($phone !== '') { DB::table('isp_clients')->where('reseller_id', $resellerId)->where('phone', $phone)->update(['updated_at' => now()]); self::activity($resellerId, 'client.tag', 'isp_client', 0, ['phone' => $phone, 'tag' => (string) ($action['value'] ?? $action['tag'] ?? '')]); }
                    return ['type' => 'tag', 'ok' => true, 'detail' => ['phone' => $phone, 'tag' => $action['value'] ?? null]];
                case 'coupon':
                    $code = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string) ($action['code'] ?? 'WF'.now()->format('ymd'))) ?: 'WF', 0, 16));
                    DB::table('coupon_codes')->insert(['reseller_id' => $resellerId, 'code' => $code, 'kind' => (string) ($action['kind'] ?? 'percent'), 'value' => (float) ($action['value'] ?? 5), 'max_uses' => (int) ($action['max_uses'] ?? 1), 'used_count' => 0, 'per_client_limit' => 1, 'enabled' => true, 'starts_at' => now(), 'ends_at' => now()->addDays((int) ($action['days'] ?? 7)), 'created_by' => 0, 'created_at' => now(), 'updated_at' => now()]);
                    return ['type' => 'coupon', 'ok' => true, 'detail' => ['code' => $code]];
                case 'note':
                default:
                    self::activity($resellerId, 'workflow.note', 'reseller_workflow', (int) $flow->id, ['note' => mb_substr(TemplateRenderer::render((string) ($action['body'] ?? $action['note'] ?? ''), $vars)['body'], 0, 500)]);
                    return ['type' => 'note', 'ok' => true];
            }
        } catch (Throwable $e) { return ['type' => $type, 'ok' => false, 'error' => class_basename($e).': '.$e->getMessage()]; }
    }

    /** @return string[] */
    public static function ownerPhones(int $resellerId): array
    {
        $ids = DB::table('reseller_members')->where('reseller_id', $resellerId)->whereIn('role', ['owner', 'manager'])->pluck('user_id')->all();
        return $ids ? array_values(array_filter(DB::table('users')->whereIn('id', $ids)->whereNotNull('phone')->pluck('phone')->all())) : [];
    }

    public static function activity(int $resellerId, string $action, string $entity, int $entityId, array $meta = []): void
    {
        try {
            if (! Schema::hasTable('activity_entries')) { return; }
            DB::table('activity_entries')->insert(['reseller_id' => $resellerId, 'actor' => (string) ($meta['actor'] ?? 'workflow'), 'action' => $action, 'entity' => $entity, 'ip' => (string) ($meta['ip'] ?? ''), 'reason' => (string) ($meta['reason'] ?? ''), 'before' => json_encode($meta['before'] ?? null), 'after' => json_encode($meta['after'] ?? $meta), 'created_at' => now(), 'updated_at' => now()]);
        } catch (Throwable) {}
    }
}
