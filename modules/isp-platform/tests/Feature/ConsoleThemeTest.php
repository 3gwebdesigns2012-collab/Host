<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Console theme per reseller (12.06): persisted on the reseller, manager-only, default light; the dark stylesheet only contains [data-theme="dark"] rules. */
final class ConsoleThemeTest extends TestCase
{
    use RefreshDatabase;

    private string $ownerToken = '';
    private string $agentToken = '';
    private int $reseller = 0;

    protected function setUp(): void
    {
        parent::setUp(); $now = now();
        $this->reseller = $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $owner = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => 'owner@kahawa.test', 'phone' => '+254700000001', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $agent = DB::table('users')->insertGetId(['name' => 'Agent', 'email' => 'agent@kahawa.test', 'phone' => '+254700000002', 'role' => 'reseller', 'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $owner, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $reseller, 'user_id' => $agent, 'role' => 'agent', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = \App\Models\User::find($owner)->createToken('owner')->plainTextToken;
        $this->agentToken = \App\Models\User::find($agent)->createToken('agent')->plainTextToken;
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    public function test_theme_defaults_to_light_and_only_managers_can_change_it(): void
    {
        $r = $this->as($this->ownerToken)->getJson('/api/reseller/preferences');
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('light', $r->json('theme'));
        $this->assertSame(['light', 'dark'], $r->json('themes'));

        $this->as($this->agentToken)->getJson('/api/reseller/preferences')->assertStatus(200)->assertJsonPath('theme', 'light');
        $this->as($this->agentToken)->putJson('/api/reseller/preferences', ['theme' => 'dark'])->assertStatus(403);

        $r = $this->as($this->ownerToken)->putJson('/api/reseller/preferences', ['theme' => 'dark']);
        $this->assertSame(200, $r->status(), $r->content());
        $this->assertSame('dark', $r->json('theme'));
        $this->assertSame('dark', DB::table('resellers')->where('id', $this->reseller)->value('console_theme'));
        $this->assertSame(1, DB::table('audit_events')->where('event', 'reseller.console_theme_changed')->count());
        $this->as($this->agentToken)->getJson('/api/reseller/preferences')->assertJsonPath('theme', 'dark');

        $this->as($this->ownerToken)->putJson('/api/reseller/preferences', ['theme' => 'neon'])->assertStatus(422);
        $this->as($this->ownerToken)->putJson('/api/reseller/preferences', [])->assertStatus(422);
        $this->as($this->ownerToken)->putJson('/api/reseller/preferences', ['theme' => 'light'])->assertJsonPath('theme', 'light');
        $this->app['auth']->forgetGuards(); $this->flushHeaders()->withHeaders(['Accept' => 'application/json'])->putJson('/api/reseller/preferences', ['theme' => 'dark'])->assertStatus(401);
    }

    public function test_the_dark_stylesheet_only_contains_rules_scoped_to_the_dark_theme(): void
    {
        foreach ([public_path('assets/console-dark.css'), base_path('public_html/assets/console-dark.css')] as $path) {
            $this->assertFileExists($path);
            $css = (string)file_get_contents($path);
            // Strip comments, then every selector list in the sheet must start with [data-theme="dark"]
            $css = preg_replace('#/\*.*?\*/#s', '', $css) ?? '';
            foreach (preg_split('/\}/', $css) ?: [] as $block) {
                $block = trim($block);
                if ($block === '') { continue; }
                $this->assertStringStartsWith('[data-theme="dark"]', $block, 'unscoped rule would leak into the light theme: '.$block);
            }
            $this->assertStringContainsString('[data-theme="dark"] body', $css);
        }
        $dashboard = (string)file_get_contents(resource_path('views/dashboard.blade.php'));
        $this->assertStringContainsString('/assets/console-dark.css', $dashboard);
        $this->assertStringContainsString('id="themeToggle"', $dashboard);
        $this->assertStringContainsString("api('/api/reseller/preferences'", $dashboard);
        $this->assertStringNotContainsString('data-theme="dark"', substr_count($dashboard, 'data-theme') ? (string)preg_replace('/<script.*?<\/script>/s', '', $dashboard) : $dashboard, 'the html tag carries no hard-coded dark theme');
    }
}
