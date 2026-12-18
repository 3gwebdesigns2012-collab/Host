<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Extension\AiProviders;
use App\Services\Platform\MailSettings;
use App\Services\Platform\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class ConsoleServiceSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        MailSettings::flush();
        AiProviders::flush();
        PlatformSettings::flush();
        Http::preventStrayRequests();
    }

    private function adminToken(): string
    {
        $id = DB::table('users')->insertGetId(['name' => 'Admin', 'email' => 'admin-settings@example.test', 'role' => 'main_admin', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        return User::findOrFail($id)->createToken('test')->plainTextToken;
    }

    public function test_mail_settings_require_admin_and_keep_password_secret(): void
    {
        $this->getJson('/api/admin/mail-settings')->assertUnauthorized();
        $token = $this->adminToken();
        $this->withToken($token)->getJson('/api/admin/mail-settings')->assertOk()->assertJsonPath('settings.enabled', false);
        $response = $this->withToken($token)->putJson('/api/admin/mail-settings', ['enabled' => true, 'mailer' => 'smtp', 'host' => 'smtp.example.test', 'port' => 465, 'scheme' => 'smtps', 'username' => 'user', 'password' => 'mail-secret', 'from_address' => 'user@example.test']);
        $response->assertOk()->assertJsonPath('settings.password_set', true)->assertDontSee('mail-secret');
        self::assertSame('mail-secret', Crypt::decryptString(DB::table('mail_settings')->where('id', 1)->value('password_encrypted')));
        $this->withToken($token)->putJson('/api/admin/mail-settings', ['enabled' => true, 'mailer' => 'smtp', 'host' => 'smtp.example.test', 'port' => 465, 'from_address' => 'user@example.test', 'password' => ''])->assertOk();
        self::assertSame('mail-secret', Crypt::decryptString(DB::table('mail_settings')->where('id', 1)->value('password_encrypted')));
    }

    public function test_provider_keys_are_encrypted_and_assistant_uses_editable_guide(): void
    {
        $token = $this->adminToken();
        $this->withToken($token)->putJson('/api/admin/ai-providers/openai', ['enabled' => true, 'model' => 'gpt-4o-mini', 'api_key' => 'provider-secret'])->assertOk()->assertDontSee('provider-secret');
        self::assertSame('provider-secret', Crypt::decryptString(DB::table('ai_providers')->where('provider', 'openai')->value('api_key_encrypted')));
        \App\Services\Platform\PlatformSettings::put('brand', ['name' => 'Zuri Networks']);
        $this->withToken($token)->putJson('/api/admin/assistant', ['enabled' => true, 'allow_provider' => false, 'greeting' => 'Welcome', 'extra_guide' => '', 'guide_override' => "## Router setup\n\nUse the documented router setup steps."])->assertOk();
        $this->withToken($token)->postJson('/api/admin/assistant/ask', ['question' => 'How do I set up my router?'])->assertOk()->assertJsonPath('source', 'guide')->assertSee('documented router setup steps');
        $defaultGuide = \App\Services\Extension\AssistantService::describe()['default_guide'];
        self::assertStringContainsString('comment="Zuri Networks provisioning (API only)"', $defaultGuide);
        self::assertStringNotContainsString('{{brand}}', $defaultGuide);
    }

    public function test_reseller_setup_assistant_hides_provider_identifiers_and_keys(): void
    {
        $admin = $this->adminToken();
        $this->withToken($admin)->putJson('/api/admin/ai-providers/groq', ['enabled' => true, 'model' => 'openai/gpt-oss-120b', 'api_key' => 'gsk-example-test'])->assertOk();
        $this->withToken($admin)->putJson('/api/admin/assistant', ['enabled' => true, 'allow_provider' => true, 'greeting' => 'Welcome', 'guide_override' => "## Router setup\n\nRegister the router in the console."])->assertOk();
        Http::fake(['api.groq.com/openai/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => 'Register the router in the console.']]]], 200)]);
        $rid = DB::table('resellers')->insertGetId(['name' => 'Test ISP', 'slug' => 'groq-test-isp', 'status' => 'active', 'subscription_ends_at' => now()->addDays(30), 'created_at' => now(), 'updated_at' => now()]);
        $uid = DB::table('users')->insertGetId(['name' => 'Test reseller', 'email' => 'groq-reseller@example.test', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('reseller_members')->insert(['reseller_id' => $rid, 'user_id' => $uid, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => now(), 'updated_at' => now()]);
        $token = User::findOrFail($uid)->createToken('test')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $status = $this->withToken($token)->getJson('/api/reseller/assistant')->assertOk()->assertJsonPath('ai_active', true);
        $this->assertArrayNotHasKey('provider', $status->json());
        $this->assertArrayNotHasKey('model', $status->json());
        $answer = $this->withToken($token)->postJson('/api/reseller/assistant/ask', ['question' => 'How do I set up my router?'])
            ->assertOk()->assertJsonPath('source', 'provider')->assertSee('Register the router')->assertDontSee('gsk-example-test');
        $this->assertArrayNotHasKey('provider', $answer->json());
        $this->assertArrayNotHasKey('model', $answer->json());
        $this->assertStringNotContainsString('groq', strtolower($answer->content()));
        $this->assertStringNotContainsString('openai/gpt-oss-120b', $answer->content());
        $translation = $this->withToken($token)->postJson('/api/reseller/ext/ai/translate', ['text' => 'Hello, welcome to our network.', 'target' => 'sw'])
            ->assertCreated()->assertDontSee('gsk-example-test');
        $this->assertArrayNotHasKey('provider', $translation->json());
        $this->assertArrayNotHasKey('model', $translation->json());
        $this->assertStringNotContainsString('groq', strtolower($translation->content()));
        $this->assertStringNotContainsString('openai/gpt-oss-120b', $translation->content());
        Http::assertSent(fn ($request) => $request->url() === 'https://api.groq.com/openai/v1/chat/completions' && $request->hasHeader('Authorization', 'Bearer gsk-example-test') && $request['model'] === 'openai/gpt-oss-120b');
    }
}
