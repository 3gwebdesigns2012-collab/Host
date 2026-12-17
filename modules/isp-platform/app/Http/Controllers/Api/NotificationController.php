<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Notifications\Notifier;
use App\Services\Notifications\CampaignService;
use App\Services\Notifications\TemplateCatalog;
use App\Services\Notifications\WhatsAppService;
use App\Services\Tenancy\ResellerTenantResolver;
use App\Support\ResellerRolePolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Templated notifications (SMS / WhatsApp bodies per event) and the reseller's WhatsApp channel settings. */
final class NotificationController extends Controller
{
    private function tenant(Request $r): int { return app(ResellerTenantResolver::class)->resolve($r); }
    private function assertManager(Request $r, int $tenant): void
    {
        $user = $r->user(); $role = $user ? DB::table('reseller_members')->where('reseller_id', $tenant)->where('user_id', $user->id)->value('role') : null;
        abort_unless($user && ResellerRolePolicy::canManage((string)$user->role, $role), 403, 'Your account and reseller membership do not permit notification configuration changes.');
    }
    private function assertOperator(Request $r, int $tenant): void
    {
        $user = $r->user(); $role = $user ? DB::table('reseller_members')->where('reseller_id', $tenant)->where('user_id', $user->id)->value('role') : null;
        abort_unless($user && ResellerRolePolicy::canOperate((string)$user->role, $role), 403, 'Your account and reseller membership do not permit sending notifications.');
    }
    private function admin(Request $r): void { abort_unless($r->user()?->role === 'main_admin' && \App\Services\Platform\PlatformSettings::admin2faSatisfied($r->user()->two_factor_enabled), 403); }

    public function templates(Request $request, Notifier $notifier)
    {
        $tenant = $this->tenant($request);
        $rows = DB::table('notification_templates')->where('reseller_id', $tenant)->get()->keyBy('event');
        return response()->json(['templates' => array_map(static function (string $event) use ($rows, $notifier, $tenant): array {
            return $notifier->template($tenant, $event) + ['default_sms_body' => TemplateCatalog::defaultSms($event), 'description' => TemplateCatalog::EVENTS[$event]['description']];
        }, TemplateCatalog::events())]);
    }

    public function updateTemplate(Request $request, Notifier $notifier, string $event)
    {
        $tenant = $this->tenant($request); $this->assertManager($request, $tenant);
        abort_unless(in_array($event, TemplateCatalog::events(), true), 404, 'Unknown notification event.');
        $d = $request->validate(['enabled' => 'sometimes|boolean', 'sms_body' => 'nullable|string|max:480', 'whatsapp_body' => 'nullable|string|max:1000']);
        $body = array_filter(['enabled' => $d['enabled'] ?? null, 'sms_body' => $d['sms_body'] ?? null, 'whatsapp_body' => $d['whatsapp_body'] ?? null], static fn($v) => $v !== null);
        abort_if($body === [], 422, 'Nothing to update.');
        $now = now();
        DB::table('notification_templates')->updateOrInsert(['reseller_id' => $tenant, 'event' => $event], $body + ['updated_by' => $request->user()->id, 'updated_at' => $now, 'created_at' => $now]);
        DB::table('audit_events')->insert(['reseller_id' => $tenant, 'actor_id' => $request->user()->id, 'event' => 'notification.template_updated', 'subject_type' => 'notification_template', 'subject_id' => $event, 'metadata' => json_encode(array_keys($body)), 'ip_address' => $request->ip(), 'created_at' => $now]);
        return response()->json(['template' => $notifier->template($tenant, $event)]);
    }

    public function resetTemplate(Request $request, Notifier $notifier, string $event)
    {
        $tenant = $this->tenant($request); $this->assertManager($request, $tenant);
        abort_unless(in_array($event, TemplateCatalog::events(), true), 404, 'Unknown notification event.');
        DB::table('notification_templates')->where('reseller_id', $tenant)->where('event', $event)->delete();
        return response()->json(['template' => $notifier->template($tenant, $event)]);
    }

    public function preview(Request $request, Notifier $notifier)
    {
        $tenant = $this->tenant($request);
        $d = $request->validate(['event' => 'required|string|in:'.implode(',', TemplateCatalog::events()), 'sms_body' => 'nullable|string|max:480', 'whatsapp_body' => 'nullable|string|max:1000']);
        $template = $notifier->template($tenant, $d['event']);
        $vars = array_merge($notifier->baseVars($tenant), ['name' => 'Ann', 'package' => 'Daily 10M', 'amount' => '116.00', 'reference' => 'MP-DEMO123', 'code' => 'ABCD-EFGH-IJKL-MN', 'validity' => '1 day', 'minutes' => '60', 'username' => 'nb-s123', 'password' => 'demo-pass', 'expires_at' => now()->addDay()->format('d M Y H:i')]);
        return response()->json([
            'sms' => TemplateCatalog::render($d['sms_body'] ?? $template['sms_body'], $vars),
            'whatsapp' => TemplateCatalog::render($d['whatsapp_body'] ?? $template['whatsapp_body'], $vars),
            'sms_placeholders' => TemplateCatalog::placeholders($d['sms_body'] ?? $template['sms_body']),
        ]);
    }

    public function whatsappSettings(Request $request, WhatsAppService $whatsapp)
    {
        $tenant = $this->tenant($request);
        return response()->json(['settings' => $whatsapp->settings($tenant)]);
    }

    public function saveWhatsapp(Request $request, WhatsAppService $whatsapp)
    {
        $tenant = $this->tenant($request); $this->assertManager($request, $tenant);
        $d = $request->validate([
            'provider' => 'sometimes|required|in:whatsapp_meta,whatsapp_africastalking', 'enabled' => 'sometimes|boolean', 'is_active' => 'sometimes|boolean',
            'access_token' => 'nullable|string|min:8|max:512', 'phone_number_id' => 'nullable|string|max:40',
            'template_name' => 'nullable|string|max:120', 'template_language' => 'nullable|string|max:12', 'template_params' => 'nullable|string|max:200',
            'api_key' => 'nullable|string|min:8|max:512', 'username' => 'nullable|string|max:120', 'wa_number' => 'nullable|string|max:20',
        ]);
        try { $settings = $whatsapp->save($tenant, $d, $request->user()->id); }
        catch (\Throwable $e) { return response()->json(['message' => $e->getMessage()], 422); }
        $now = now();
        DB::table('audit_events')->insert(['reseller_id' => $tenant, 'actor_id' => $request->user()->id, 'event' => 'whatsapp.provider_configured', 'subject_type' => 'sms_provider_settings', 'subject_id' => (string)$settings['provider'], 'metadata' => json_encode(['provider' => $settings['provider'], 'active' => $settings['is_active']]), 'ip_address' => $request->ip(), 'created_at' => $now]);
        return response()->json(['settings' => $settings]);
    }

    public function testWhatsapp(Request $request, WhatsAppService $whatsapp)
    {
        $tenant = $this->tenant($request); $this->assertOperator($request, $tenant);
        $d = $request->validate(['to' => 'required|string|max:32']);
        try { $result = $whatsapp->test($tenant, $d['to']); }
        catch (\Throwable $e) { return response()->json(['message' => $e->getMessage()], 422); }
        return response()->json(['provider' => $result['provider'], 'accepted' => $result['accepted'], 'sent' => $result['sent'], 'failed' => $result['failed'], 'results' => $result['results'], 'error' => $result['error'] ?? null, 'message' => $result['error'] ?? ($result['accepted'] ? null : 'WhatsApp delivery failed; see results.')], $result['accepted'] ? 202 : 502);
    }

    public function campaigns(Request $request)
    {
        $tenant = $this->tenant($request);
        return response()->json(['campaigns' => DB::table('sms_campaigns')->where('reseller_id', $tenant)->orderByDesc('id')->limit(100)->get(), 'audiences' => CampaignService::AUDIENCES]);
    }

    public function audienceCount(Request $request, CampaignService $campaigns)
    {
        $tenant = $this->tenant($request);
        $d = $request->validate(['audience' => 'required|in:'.implode(',', array_keys(CampaignService::AUDIENCES))]);
        return response()->json(['audience' => $d['audience'], 'count' => count($campaigns->recipients($tenant, $d['audience']))]);
    }

    public function createCampaign(Request $request, CampaignService $campaigns)
    {
        $tenant = $this->tenant($request); $this->assertManager($request, $tenant);
        $d = $request->validate([
            'name' => 'required|string|max:120', 'message' => 'required|string|max:1000',
            'audience' => 'required|in:'.implode(',', array_keys(CampaignService::AUDIENCES)), 'channels' => 'nullable|in:'.implode(',', CampaignService::CHANNELS),
            'scheduled_at' => 'nullable|date|after_or_equal:now',
        ]);
        $campaign = $campaigns->create($tenant, $d, $request->user()->id);
        $now = now();
        DB::table('audit_events')->insert(['reseller_id' => $tenant, 'actor_id' => $request->user()->id, 'event' => 'campaign.created', 'subject_type' => 'sms_campaign', 'subject_id' => (string)$campaign->id, 'metadata' => json_encode(['audience' => $d['audience'], 'channels' => $campaign->channels, 'scheduled_at' => $campaign->scheduled_at, 'status' => $campaign->status]), 'ip_address' => $request->ip(), 'created_at' => $now]);
        return response()->json(['campaign' => $campaign], 201);
    }

    public function cancelCampaign(Request $request, CampaignService $campaigns, int $id)
    {
        $tenant = $this->tenant($request); $this->assertManager($request, $tenant);
        return response()->json(['campaign' => $campaigns->cancel($tenant, $id)]);
    }

    public function adminWhatsappSettings(Request $request, WhatsAppService $whatsapp)
    {
        $this->admin($request);
        return response()->json(['settings' => $whatsapp->settings(0, true)]);
    }

    public function adminSaveWhatsapp(Request $request, WhatsAppService $whatsapp)
    {
        $this->admin($request);
        $d = $request->validate([
            'provider' => 'sometimes|required|in:whatsapp_meta,whatsapp_africastalking', 'enabled' => 'sometimes|boolean', 'is_active' => 'sometimes|boolean',
            'access_token' => 'nullable|string|min:8|max:512', 'phone_number_id' => 'nullable|string|max:40',
            'template_name' => 'nullable|string|max:120', 'template_language' => 'nullable|string|max:12', 'template_params' => 'nullable|string|max:200',
            'api_key' => 'nullable|string|min:8|max:512', 'username' => 'nullable|string|max:120', 'wa_number' => 'nullable|string|max:20',
        ]);
        try { return response()->json(['settings' => $whatsapp->save(0, $d, $request->user()->id, true)]); }
        catch (\Throwable $e) { return response()->json(['message' => $e->getMessage()], 422); }
    }
}
