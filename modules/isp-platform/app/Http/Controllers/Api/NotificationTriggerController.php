<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Notifications\NotificationTriggers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Main-admin maintenance of notification triggers (Settings → Notifications): which situations are announced,
 * to whom, over which channels, how long before, and the wording. Built-in triggers can be edited and
 * disabled but not deleted; custom triggers (any supported kind) can be added and deleted.
 */
final class NotificationTriggerController extends Controller
{
    /** Kinds whose audience is the reseller owner; every other kind addresses the reseller's customers. */
    private const OWNER_KINDS = ['reseller_subscription_expiring', 'reseller_subscription_expired', 'reseller_suspended', 'platform_payment_received', 'platform_invoice_overdue', 'router_offline', 'router_back_online', 'daily_sales_summary', 'weekly_sales_summary', 'new_customer_registered'];

    public function index()
    {
        $rows = DB::table('notification_triggers')->orderBy('sort_order')->orderBy('id')->get();
        return response()->json([
            'triggers' => array_map(fn (object $r): array => $this->present($r), $rows->all()),
            'kinds' => NotificationTriggers::KINDS, 'channels' => NotificationTriggers::CHANNELS, 'audiences' => NotificationTriggers::AUDIENCES,
            'recent' => DB::table('notification_log as n')->join('resellers as r', 'r.id', '=', 'n.reseller_id')
                ->whereIn('n.event', static fn ($q) => $q->select('code')->from('notification_triggers'))
                ->orderByDesc('n.id')->limit(25)->get(['n.id', 'n.reseller_id', 'r.name as reseller', 'n.event', 'n.subject', 'n.recipient', 'n.status', 'n.created_at']),
        ]);
    }

    public function store(Request $request)
    {
        $d = $request->validate(array_merge(self::rules(), ['name' => 'required|string|max:120', 'kind' => 'required|string|max:40', 'body' => 'required|string|max:1500']));
        abort_unless(isset(NotificationTriggers::KINDS[$d['kind']]), 422, 'Unknown trigger kind.');
        $d += ['channels' => in_array($d['kind'], self::OWNER_KINDS, true) ? ['email', 'sms'] : ['sms', 'whatsapp'], 'enabled' => true, 'sort_order' => 100];
        $code = $d['code'] ?? ('custom-'.Str::slug(Str::limit($d['name'], 24, '')).'-'.Str::lower(Str::random(4)));
        abort_unless(preg_match('/^[a-z0-9][a-z0-9_\-]{2,39}$/', $code) === 1, 422, 'Code must be 3-40 characters: lower-case letters, digits, dashes or underscores.');
        abort_if(DB::table('notification_triggers')->where('code', $code)->exists(), 422, 'Another trigger already uses that code.');
        $this->assertOffset($d['kind'], $d['offset_minutes'] ?? null);
        $row = self::row($d + ['code' => $code], $code, in_array($d['kind'], self::OWNER_KINDS, true) ? 'reseller_owner' : 'customer', false);
        $id = DB::transaction(function () use ($request, $row) {
            $id = DB::table('notification_triggers')->insertGetId($row + ['created_at' => now(), 'updated_at' => now()]);
            DB::table('audit_events')->insert(['actor_id' => $request->user()->id, 'event' => 'platform.notification_trigger_created', 'subject_type' => 'notification_trigger', 'subject_id' => (string)$id, 'metadata' => json_encode(['code' => $row['code'], 'kind' => $row['kind']]), 'ip_address' => $request->ip(), 'created_at' => now()]);
            return $id;
        });
        return response()->json(['trigger' => $this->present(DB::table('notification_triggers')->where('id', $id)->first())], 201);
    }

    public function update(Request $request, int $id)
    {
        $trigger = DB::table('notification_triggers')->where('id', $id)->first();
        abort_unless($trigger, 404, 'Unknown trigger.');
        $d = $request->validate(self::rules());
        if (array_key_exists('kind', $d) && $d['kind'] !== $trigger->kind) { abort_unless(! (bool)$trigger->built_in, 422, 'Built-in triggers keep their kind; add a custom trigger for another situation.'); }
        $kind = $d['kind'] ?? $trigger->kind;
        abort_unless(isset(NotificationTriggers::KINDS[$kind]), 422, 'Unknown trigger kind.');
        $this->assertOffset($kind, $d['offset_minutes'] ?? $trigger->offset_minutes);
        // Only the fields present in the request change; code and built_in flag are immutable.
        $row = self::row($d + ['kind' => $kind], $trigger->code, in_array($kind, self::OWNER_KINDS, true) ? 'reseller_owner' : 'customer', (bool)$trigger->built_in);
        unset($row['code']);
        DB::transaction(function () use ($request, $trigger, $row) {
            DB::table('notification_triggers')->where('id', $trigger->id)->update($row + ['updated_at' => now()]);
            DB::table('audit_events')->insert(['actor_id' => $request->user()->id, 'event' => 'platform.notification_trigger_updated', 'subject_type' => 'notification_trigger', 'subject_id' => (string)$trigger->id, 'metadata' => json_encode(['code' => $trigger->code, 'fields' => array_keys($row)]), 'ip_address' => $request->ip(), 'created_at' => now()]);
        });
        return response()->json(['trigger' => $this->present(DB::table('notification_triggers')->where('id', $id)->first())]);
    }

    public function destroy(Request $request, int $id)
    {
        $trigger = DB::table('notification_triggers')->where('id', $id)->first();
        abort_unless($trigger, 404, 'Unknown trigger.');
        abort_if((bool)$trigger->built_in, 422, 'Built-in triggers cannot be deleted — disable it instead.');
        DB::transaction(function () use ($request, $trigger) {
            DB::table('notification_triggers')->where('id', $trigger->id)->delete();
            DB::table('audit_events')->insert(['actor_id' => $request->user()->id, 'event' => 'platform.notification_trigger_deleted', 'subject_type' => 'notification_trigger', 'subject_id' => (string)$trigger->id, 'metadata' => json_encode(['code' => $trigger->code]), 'ip_address' => $request->ip(), 'created_at' => now()]);
        });
        return response()->json(['deleted' => $id]);
    }

    /** @return array<string,string> */
    private static function rules(): array
    {
        return [
            'code' => 'nullable|string|max:40', 'name' => 'sometimes|required|string|max:120', 'kind' => 'sometimes|required|string|max:40', 'description' => 'nullable|string|max:600',
            'channels' => 'sometimes|required|array|min:1', 'channels.*' => 'string|in:email,sms,whatsapp',
            'offset_minutes' => 'nullable|integer|min:0|max:44640', 'subject' => 'nullable|string|max:160',
            'body' => 'sometimes|required|string|max:1500', 'enabled' => 'sometimes|boolean', 'sort_order' => 'sometimes|integer|min:0|max:1000',
        ];
    }

    /** Timing kinds need an offset; the customer bundle reminders only support the 60- and 10-minute windows. */
    private function assertOffset(string $kind, ?int $offset): void
    {
        if ($kind === 'reseller_subscription_expiring') { abort_unless($offset !== null && $offset > 0, 422, 'This trigger needs offset_minutes (minutes before the package ends, e.g. 4320 for 72 hours).'); }
        if ($kind === 'session_expiry_reminder') { abort_unless(in_array($offset, [60, 10], true), 422, 'Bundle reminders support offset_minutes 60 or 10.'); }
    }

    /**
     * Column values for the keys present in the validated input (kind/audience/built_in are derived, never taken from the client).
     * @param array<string,mixed> $d @return array<string,mixed>
     */
    private static function row(array $d, string $code, string $audience, bool $builtIn): array
    {
        $row = ['kind' => (string)$d['kind'], 'audience' => $audience, 'built_in' => $builtIn];
        if (array_key_exists('code', $d)) { $row['code'] = $code; }
        if (array_key_exists('name', $d)) { $row['name'] = (string)$d['name']; }
        if (array_key_exists('description', $d)) { $row['description'] = $d['description'] === null ? null : (string)$d['description']; }
        if (array_key_exists('channels', $d)) { $row['channels'] = json_encode(array_values(array_unique((array)$d['channels']))); }
        if (array_key_exists('offset_minutes', $d)) { $row['offset_minutes'] = $d['offset_minutes'] === null ? null : (int)$d['offset_minutes']; }
        if (array_key_exists('subject', $d)) { $row['subject'] = $d['subject'] === null ? null : (string)$d['subject']; }
        if (array_key_exists('body', $d)) { $row['body'] = (string)$d['body']; $row['variables'] = json_encode(\App\Services\Notifications\TemplateCatalog::placeholders((string)$d['body'])); }
        if (array_key_exists('enabled', $d)) { $row['enabled'] = (bool)$d['enabled']; }
        if (array_key_exists('sort_order', $d)) { $row['sort_order'] = (int)$d['sort_order']; }
        return $row;
    }

    /** @return array<string,mixed> */
    private function present(object $r): array
    {
        $r->channels = json_decode((string)$r->channels, true) ?: []; $r->variables = json_decode((string)$r->variables, true) ?: [];
        $r->enabled = (bool)$r->enabled; $r->built_in = (bool)$r->built_in;
        return (array)$r;
    }
}
