<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Extension\AiGateway;
use App\Services\Extension\AiProviders;
use App\Services\Extension\AssistantService;
use App\Services\Platform\AuditHashChain;
use App\Services\Platform\BrandedEmail;
use App\Services\Platform\MailSettings;
use App\Services\Platform\PlatformSettings;
use App\Services\Tenancy\ResellerTenantResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Console-managed services that are not a generic record page: the SMTP server (mail_settings), the AI providers and
 * their keys (ai_providers), the reseller assistant and its guide (assistant_settings), and the assistant itself.
 *
 * The admin half is main-administrator only (same guard as the other platform pages) and is the only place where
 * provider keys are entered; a reseller can never read or write them. The reseller half answers from the built-in
 * guide, optionally through the activated provider, and only ever sees its own reseller's data.
 */
final class ConsoleSettingsController extends Controller
{
    private function guard(Request $request): void
    {
        abort_unless($request->user()?->role === 'main_admin' && PlatformSettings::admin2faSatisfied($request->user()->two_factor_enabled), 403, 'Main-administrator access is required.');
    }

    // ------------------------------------------------------------------------------ SMTP
    public function mail(Request $request)
    {
        $this->guard($request);
        return response()->json(MailSettings::describe());
    }

    public function saveMail(Request $request)
    {
        $this->guard($request);
        $d = $request->validate([
            'enabled' => 'required|boolean', 'mailer' => 'required|in:smtp,sendmail,log',
            'host' => 'nullable|string|max:190', 'port' => 'nullable|integer|min:1|max:65535', 'scheme' => 'nullable|in:smtps,tls',
            'username' => 'nullable|string|max:190', 'password' => 'nullable|string|max:255', 'clear_password' => 'nullable|boolean',
            'from_address' => 'nullable|email|max:190', 'from_name' => 'nullable|string|max:120', 'ehlo_domain' => 'nullable|string|max:190',
        ]);
        return response()->json(MailSettings::save($d, (int) $request->user()->id));
    }

    public function testMail(Request $request)
    {
        $this->guard($request);
        $d = $request->validate(['to' => 'required|email|max:255']);
        $result = MailSettings::sendTest($d['to']);
        AuditHashChain::record(['actor_id' => $request->user()->id, 'event' => 'platform.mail_test_sent', 'subject_type' => 'mail_settings', 'subject_id' => '1', 'metadata' => json_encode(['ok' => $result['ok'], 'to' => $d['to']])]);
        return response()->json($result, $result['ok'] ? 200 : 502);
    }

    /** Admin-only HTML preview; the browser displays the same shared template in a script-disabled iframe. */
    public function emailPreview(Request $request)
    {
        $this->guard($request);
        $d = $request->validate(['recipient' => 'nullable|email|max:190']);
        return response()->json(['html' => BrandedEmail::previewHtml($d['recipient'] ?? null)]);
    }

    // ------------------------------------------------------------------------------ AI providers
    public function aiProviders(Request $request)
    {
        $this->guard($request);
        return response()->json(AiProviders::describe() + ['features' => $this->aiFeatureRows()]);
    }

    public function saveAiProvider(Request $request, string $provider)
    {
        $this->guard($request);
        $d = $request->validate([
            'enabled' => 'required|boolean', 'api_key' => 'nullable|string|max:400', 'clear_key' => 'nullable|boolean',
            'model' => 'nullable|string|max:80', 'base_url' => 'nullable|string|max:255', 'priority' => 'nullable|integer|min:1|max:999',
        ]);
        return response()->json(AiProviders::save($provider, $d, (int) $request->user()->id));
    }

    public function testAiProvider(Request $request, string $provider)
    {
        $this->guard($request);
        $result = AiProviders::test($provider, (int) $request->user()->id);
        if (! $result['ok']) { $result['message'] = $result['result']; }
        return response()->json($result, $result['ok'] ? 200 : 502);
    }

    /** Which model is registered per AI feature and whether the gateway can answer right now. */
    private function aiFeatureRows(): array
    {
        $rows = [];
        try {
            foreach (DB::table('ai_models')->whereNull('deleted_at')->orderBy('id')->get() as $m) {
                $rows[] = ['feature' => $m->feature, 'provider' => $m->provider, 'model' => $m->model, 'api_key_env' => $m->api_key_env, 'enabled' => (bool) $m->enabled,
                    'honest_mode' => (bool) $m->honest_mode, 'usable' => AiGateway::candidates((string) $m->feature) !== []];
            }
        } catch (Throwable) {}
        return $rows;
    }

    // ------------------------------------------------------------------------------ Assistant (admin)
    public function assistant(Request $request)
    {
        $this->guard($request);
        return response()->json(AssistantService::describe() + ['ai' => AiGateway::status()]);
    }

    public function saveAssistant(Request $request)
    {
        $this->guard($request);
        $d = $request->validate(['enabled' => 'required|boolean', 'allow_provider' => 'required|boolean', 'greeting' => 'nullable|string|max:255', 'extra_guide' => 'nullable|string|max:20000', 'guide_override' => 'nullable|string|max:200000']);
        AssistantService::saveSettings($d, (int) $request->user()->id);
        return response()->json(AssistantService::describe() + ['ai' => AiGateway::status()]);
    }

    public function askAssistantAdmin(Request $request)
    {
        $this->guard($request);
        $d = $request->validate(['question' => 'required|string|min:3|max:1000']);
        return response()->json(AssistantService::answer($d['question'], null, (int) $request->user()->id));
    }

    // ------------------------------------------------------------------------------ Assistant (reseller)
    public function assistantStatus(Request $request)
    {
        return response()->json(AssistantService::status());
    }

    public function assistantAsk(Request $request)
    {
        $user = $request->user();
        abort_unless($user, 401);
        $tenant = app(ResellerTenantResolver::class)->resolve($request, ['reseller', 'reseller_admin', 'owner', 'agent']);
        $d = $request->validate(['question' => 'required|string|min:3|max:1000']);
        abort_unless(AssistantService::settings()['enabled'], 403, 'The assistant is switched off by the platform administrator.');
        return response()->json(AssistantService::answer($d['question'], $tenant, (int) $user->id));
    }
}
