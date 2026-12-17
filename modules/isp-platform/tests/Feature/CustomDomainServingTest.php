<?php
namespace Tests\Feature;

use App\Services\Platform\PlatformSettings;
use App\Services\Notifications\Notifier;
use App\Services\Routeros\HotspotPortalRedirect;
use App\Support\CustomDomain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Add-on domains, served: a verified domain of an active reseller answers with that reseller's portal from its
 * root, and nothing else of the platform is reachable on it. The reseller console manages the domains
 * (add → TXT verify → CNAME → check → live), the administrator can suspend one.
 */
final class CustomDomainServingTest extends TestCase
{
    use RefreshDatabase;

    private int $reseller = 0;
    private int $other = 0;
    private int $point = 0;
    private int $secondPoint = 0;
    private int $otherPoint = 0;
    private int $domainId = 0;
    private string $ownerToken = '';
    private string $otherToken = '';
    private string $adminToken = '';
    private string $host = 'wifi.kahawa.test';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.password_breach_check' => false, 'hashing.driver' => 'argon', 'app.url' => 'https://platform.test',
            'custom_domains.cname_target' => 'platform.test', 'custom_domains.cache_seconds' => 0, 'custom_domains.tls_secret' => 'tls-secret',
        ]);
        PlatformSettings::flush();
        $now = now();
        $this->reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa WiFi', 'slug' => 'kahawa-wifi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $this->other = DB::table('resellers')->insertGetId(['name' => 'Rival Net', 'slug' => 'rival-net', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $this->point = DB::table('sales_points')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Kahawa Stage', 'slug' => 'kahawa-stage', 'status' => 'active',
            'branding' => json_encode(['business_name' => 'Kahawa Mtaani', 'template' => 'minimal-sunset', 'headline' => 'Get Online']), 'created_at' => $now, 'updated_at' => $now]);
        $this->secondPoint = DB::table('sales_points')->insertGetId(['reseller_id' => $this->reseller, 'name' => 'Kahawa Mall', 'slug' => 'kahawa-mall', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $this->otherPoint = DB::table('sales_points')->insertGetId(['reseller_id' => $this->other, 'name' => 'Rival Stage', 'slug' => 'rival-stage', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $this->ownerToken = $this->member($this->reseller, 'owner@kahawa.test');
        $this->otherToken = $this->member($this->other, 'owner@rival.test');
        $admin = DB::table('users')->insertGetId(['name' => 'Platform Administrator', 'email' => 'owner@netbill.test', 'role' => 'main_admin',
            'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'email_verified_at' => $now, 'two_factor_enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        $this->adminToken = \App\Models\User::find($admin)->createToken('admin')->plainTextToken;

        // The migration that back-fills the packages (BillingPackageCatalog) already created Starter and Growth;
        // only their add-on-domain flag is set here, so the test says what it needs without duplicating the rows.
        $growth = $this->plan('growth', true);
        $starter = $this->plan('starter', false);
        DB::table('platform_subscriptions')->insert(['reseller_id' => $this->reseller, 'platform_plan_id' => $growth, 'status' => 'active', 'starts_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('platform_subscriptions')->insert(['reseller_id' => $this->other, 'platform_plan_id' => $starter, 'status' => 'active', 'starts_at' => $now, 'created_at' => $now, 'updated_at' => $now]);

        $this->domainId = DB::table('custom_domains')->insertGetId(['reseller_id' => $this->reseller, 'sales_point_id' => $this->point, 'domain' => $this->host,
            'verification_token' => 'remitova-verification=abc123', 'verified_at' => $now, 'ssl_status' => 'issued', 'dns_status' => 'ok', 'live_at' => $now, 'primary' => true, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function plan(string $code, bool $customDomain): int
    {
        $id = (int) DB::table('platform_plans')->where('code', $code)->value('id');
        if ($id === 0) {
            return (int) DB::table('platform_plans')->insertGetId(['code' => $code, 'name' => ucfirst($code), 'price_minor' => 199900,
                'limits' => json_encode(['custom_domain' => $customDomain]), 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('platform_plans')->where('id', $id)->update(['limits' => json_encode(['custom_domain' => $customDomain]), 'updated_at' => now()]);
        return $id;
    }

    private function member(int $resellerId, string $email): string
    {
        $now = now();
        $user = DB::table('users')->insertGetId(['name' => 'Owner', 'email' => $email, 'phone' => '+254700000001', 'role' => 'reseller',
            'password' => Hash::make('correct-horse-battery'), 'verified_at' => $now, 'email_verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('reseller_members')->insert(['reseller_id' => $resellerId, 'user_id' => $user, 'role' => 'owner', 'permissions' => json_encode(['*']), 'created_at' => $now, 'updated_at' => $now]);
        return \App\Models\User::find($user)->createToken('owner')->plainTextToken;
    }

    /**
     * Every console call in this test names the platform host (https://platform.test/…): a relative URL is resolved
     * against the previous request of the test, and after a visit to a reseller's domain that would be the wrong host.
     */
    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']);
    }

    private function clientSession(int $resellerId, string $token): void
    {
        $now = now();
        $client = DB::table('isp_clients')->insertGetId(['reseller_id' => $resellerId, 'name' => 'Ann', 'phone' => '25470000000'.($resellerId % 10), 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('client_sessions')->insert(['reseller_id' => $resellerId, 'isp_client_id' => $client, 'session_token_hash' => hash('sha256', $token), 'status' => 'active', 'paid_until' => $now->copy()->addHour(), 'created_at' => $now, 'updated_at' => $now]);
    }

    // ------------------------------------------------------------------ serving

    public function test_the_root_of_a_verified_domain_serves_the_resellers_portal(): void
    {
        DB::table('custom_domains')->where('id', $this->domainId)->update(['live_at' => null]);
        // A visit in the clear does not count: customers are handed an https address.
        $this->get('http://'.$this->host.'/')->assertStatus(200);
        self::assertNull(DB::table('custom_domains')->where('id', $this->domainId)->value('live_at'), 'plain HTTP does not make a domain live');
        $html = $this->get('https://'.$this->host.'/')->assertStatus(200)->getContent();
        self::assertStringContainsString('Kahawa Mtaani', $html);
        self::assertStringContainsString('slug:"kahawa-stage"', $html, 'the portal embedded in the page is the one bound to the domain');
        self::assertStringContainsString('hs-trust', $html);
        self::assertNotNull(DB::table('custom_domains')->where('id', $this->domainId)->value('live_at'), 'the first visit is remembered');
    }

    public function test_a_domain_without_a_binding_serves_the_first_active_portal(): void
    {
        DB::table('custom_domains')->where('id', $this->domainId)->update(['sales_point_id' => null]);
        $this->get('http://'.$this->host.'/')->assertStatus(200)->assertSee('Kahawa Mtaani');
        self::assertStringContainsString('slug:"kahawa-stage"', $this->get('http://'.$this->host.'/')->getContent());
    }

    public function test_an_unverified_or_suspended_domain_answers_with_a_notice(): void
    {
        DB::table('custom_domains')->where('id', $this->domainId)->update(['verified_at' => null]);
        $this->get('http://'.$this->host.'/')->assertStatus(404)->assertSee('not connected yet');
        DB::table('custom_domains')->where('id', $this->domainId)->update(['verified_at' => now(), 'suspended_at' => now()]);
        $this->get('http://'.$this->host.'/')->assertStatus(404)->assertSee('suspended');
        DB::table('resellers')->where('id', $this->reseller)->update(['status' => 'suspended']);
        DB::table('custom_domains')->where('id', $this->domainId)->update(['suspended_at' => null]);
        $this->get('http://'.$this->host.'/')->assertStatus(404)->assertSee('not active');
    }

    public function test_a_host_nobody_claimed_is_left_to_the_platform(): void
    {
        $this->get('http://unclaimed.test/')->assertStatus(200);
        $this->get('http://platform.test/')->assertStatus(200);
    }

    public function test_only_the_resellers_own_portals_are_served_from_their_domain(): void
    {
        $this->get('http://'.$this->host.'/connect/kahawa-stage')->assertStatus(200);
        $this->get('http://'.$this->host.'/connect/kahawa-mall')->assertStatus(200);
        $this->get('http://'.$this->host.'/connect/rival-stage')->assertStatus(404);
        $this->getJson('http://'.$this->host.'/api/portal/kahawa-stage/packages')->assertStatus(200);
        $this->getJson('http://'.$this->host.'/api/portal/rival-stage/packages')->assertStatus(404);
    }

    public function test_a_customer_session_of_another_reseller_is_not_answered_on_this_domain(): void
    {
        $this->clientSession($this->reseller, 'mine-token');
        $this->clientSession($this->other, 'theirs-token');
        $this->withHeaders(['Authorization' => 'Bearer mine-token'])->getJson('http://'.$this->host.'/api/portal/session')->assertStatus(200);
        $this->withHeaders(['Authorization' => 'Bearer theirs-token'])->getJson('http://'.$this->host.'/api/portal/session')->assertStatus(404);
    }

    public function test_the_platforms_own_pages_are_not_served_from_a_resellers_domain(): void
    {
        foreach (['/pricing', '/features', '/about', '/admin', '/admin/login', '/register', '/packages', '/status', '/kb'] as $path) {
            $this->get('http://'.$this->host.$path)->assertStatus(404);
        }
        $this->getJson('http://'.$this->host.'/api/admin/records/announcements')->assertStatus(404);
        $this->getJson('http://'.$this->host.'/api/public/status')->assertStatus(404);
        $this->get('http://'.$this->host.'/')->assertStatus(200);
    }

    public function test_the_sign_in_page_and_the_console_are_branded_for_the_domain(): void
    {
        $login = $this->get('http://'.$this->host.'/login')->assertStatus(200)->getContent();
        self::assertStringContainsString('Kahawa Mtaani', $login);
        self::assertStringNotContainsString('RemitOva', $login, 'the platform name is nowhere on a reseller\'s sign-in page');

        $console = $this->get('http://'.$this->host.'/dashboard')->assertStatus(200)->getContent();
        self::assertStringContainsString('<title>Dashboard · Kahawa Mtaani</title>', $console);
        self::assertStringContainsString('Kahawa Mtaani<small>Reseller console</small>', $console);
        $this->get('http://'.$this->host.'/reseller/domains')->assertStatus(200);
        $this->get('http://'.$this->host.'/client/dashboard')->assertStatus(200);
        // the template picker's live preview (sample data only) works on the domain too
        $this->get('http://'.$this->host.'/hotspot/preview/classic-blue')->assertStatus(200)->assertSee('hs-trust');
    }

    public function test_the_portal_on_the_resellers_domain_links_to_their_own_pages(): void
    {
        $html = $this->get('https://'.$this->host.'/')->assertStatus(200)->getContent();
        self::assertStringContainsString('href="/support"', $html);
        self::assertStringNotContainsString('href="/kb"', $html, 'the platform\'s help centre is not linked from a reseller\'s domain');
        self::assertStringNotContainsString('href="/status"', $html);
        // the same portal on the platform's own address keeps them
        $platform = $this->get('https://platform.test/connect/kahawa-stage')->assertStatus(200)->getContent();
        self::assertStringContainsString('href="/kb"', $platform);
        self::assertStringContainsString('href="/status"', $platform);
    }

    public function test_support_is_the_resellers_own_contact_page(): void
    {
        $page = $this->get('http://'.$this->host.'/support')->assertStatus(200);
        $page->assertSee('Kahawa Mtaani')->assertSee('Need help?');
        self::assertStringNotContainsString('RemitOva', $page->getContent(), 'the platform\'s support page is not shown on a reseller\'s domain');
    }

    public function test_the_console_can_be_kept_off_reseller_domains(): void
    {
        config(['custom_domains.console' => false]);
        $this->get('http://'.$this->host.'/login')->assertStatus(404);
        $this->get('http://'.$this->host.'/dashboard')->assertStatus(404);
        $this->get('http://'.$this->host.'/hotspot/preview/classic-blue')->assertStatus(404);
        $this->get('http://'.$this->host.'/')->assertStatus(200);
    }

    public function test_www_is_sent_to_the_registered_domain(): void
    {
        $this->get('http://www.'.$this->host.'/connect/kahawa-stage')->assertStatus(301)->assertRedirect('https://'.$this->host.'/connect/kahawa-stage');
    }

    public function test_legal_pages_robots_and_the_white_label_badge(): void
    {
        $this->get('http://'.$this->host.'/privacy')->assertStatus(200)->assertSee('Kahawa Mtaani')->assertSee('RemitOva');
        $this->get('http://'.$this->host.'/terms')->assertStatus(200)->assertSee('Kahawa Mtaani');
        $this->get('http://'.$this->host.'/robots.txt')->assertStatus(200)->assertSee('Disallow: /api/');
        self::assertStringContainsString('RemitOva Kenya', $this->get('http://'.$this->host.'/')->getContent());

        DB::table('whitelabel_licenses')->insert(['reseller_id' => $this->reseller, 'custom_domain' => $this->host, 'sender_domain' => '', 'badge_removed' => true,
            'status' => 'active', 'issued_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        self::assertStringNotContainsString('RemitOva Kenya', $this->get('http://'.$this->host.'/')->getContent());
        self::assertStringNotContainsString('RemitOva', $this->get('http://'.$this->host.'/privacy')->getContent());
    }

    // ------------------------------------------------------------------ the links customers are handed

    public function test_customer_links_use_the_resellers_domain_once_it_is_serving(): void
    {
        // The domain is bound to Kahawa Stage and has served its portal: that is the address customers get.
        self::assertSame('https://'.$this->host.'/', CustomDomain::portalUrl($this->point, 'kahawa-stage'));
        self::assertSame('https://'.$this->host.'/?ref=ABC', CustomDomain::portalUrl($this->point, 'kahawa-stage', 'ref=ABC'));
        self::assertSame('https://'.$this->host.'/connect/kahawa-mall', CustomDomain::portalUrl($this->secondPoint, 'kahawa-mall'));
        self::assertSame('https://'.$this->host.'/', CustomDomain::portalUrl(null, 'kahawa-wifi', '', $this->reseller));

        // The router's captive redirect, the link in every message, and the poster QR code.
        self::assertSame('https://'.$this->host.'/', HotspotPortalRedirect::portalUrl((object) ['reseller_id' => $this->reseller, 'sales_point_id' => $this->point]));
        self::assertSame('https://'.$this->host.'/', app(Notifier::class)->baseVars($this->reseller)['portal_url']);
        $this->as($this->ownerToken)->getJson('https://platform.test/api/reseller/themes/qr?slug=kahawa-stage&ref=ABC')
            ->assertStatus(200)->assertJsonPath('url', 'https://'.$this->host.'/?ref=ABC');
    }

    public function test_links_stay_on_the_platform_until_the_domain_serves(): void
    {
        $platform = 'https://platform.test/connect/kahawa-stage';
        DB::table('custom_domains')->where('id', $this->domainId)->update(['live_at' => null]);
        self::assertSame($platform, CustomDomain::portalUrl($this->point, 'kahawa-stage'));
        self::assertSame($platform, HotspotPortalRedirect::portalUrl((object) ['reseller_id' => $this->reseller, 'sales_point_id' => $this->point]));
        self::assertSame('https://platform.test/connect/kahawa-wifi', app(Notifier::class)->baseVars($this->reseller)['portal_url']);

        DB::table('custom_domains')->where('id', $this->domainId)->update(['live_at' => now()]);
        self::assertSame('https://'.$this->host.'/', CustomDomain::portalUrl($this->point, 'kahawa-stage'));
        DB::table('custom_domains')->where('id', $this->domainId)->update(['suspended_at' => now()]);
        self::assertSame($platform, CustomDomain::portalUrl($this->point, 'kahawa-stage'));
        DB::table('resellers')->where('id', $this->reseller)->update(['status' => 'suspended']);
        DB::table('custom_domains')->where('id', $this->domainId)->update(['suspended_at' => null]);
        self::assertSame($platform, CustomDomain::portalUrl($this->point, 'kahawa-stage'));
    }

    // ------------------------------------------------------------------ TLS helpers

    public function test_the_https_marker_and_the_acme_challenge(): void
    {
        $this->getJson('http://'.$this->host.'/.well-known/netbill-probe')->assertStatus(200)->assertJson(['platform' => 'remitova', 'host' => $this->host]);

        $challenge = ['domain' => $this->host, 'token' => 'tok123', 'key_authorization' => 'thumb.tok123'];
        $this->withHeaders(['X-Netbill-Tls-Secret' => 'wrong'])->postJson('https://platform.test/api/internal/acme/challenges', $challenge)->assertStatus(403);
        $this->withHeaders(['X-Netbill-Tls-Secret' => 'tls-secret'])->postJson('https://platform.test/api/internal/acme/challenges', $challenge)->assertStatus(201);
        $this->get('http://'.$this->host.'/.well-known/acme-challenge/tok123')->assertStatus(200)->assertSee('thumb.tok123');
        $this->get('http://'.$this->host.'/.well-known/acme-challenge/other')->assertStatus(404);

        // a domain nobody verified cannot be validated through the platform
        DB::table('custom_domains')->insert(['reseller_id' => $this->other, 'domain' => 'wifi.rival.test', 'verification_token' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        $this->as($this->otherToken)->getJson('https://platform.test/api/reseller/custom-domains')->assertStatus(200);
        $this->withHeaders(['X-Netbill-Tls-Secret' => 'tls-secret'])->postJson('https://platform.test/api/internal/acme/challenges', ['domain' => 'wifi.rival.test', 'token' => 'tok456', 'key_authorization' => 'thumb.tok456'])->assertStatus(422);
        $this->get('https://platform.test/.well-known/acme-challenge/tok456')->assertStatus(404);
        $this->get('http://wifi.rival.test/.well-known/acme-challenge/tok456')->assertStatus(404);

        $this->withHeaders(['X-Netbill-Tls-Secret' => 'tls-secret'])->deleteJson('https://platform.test/api/internal/acme/challenges/tok123')->assertStatus(200)->assertJson(['deleted' => true]);
        $this->get('http://'.$this->host.'/.well-known/acme-challenge/tok123')->assertStatus(404);
    }

    public function test_the_tls_ask_endpoint_only_allows_live_domains(): void
    {
        $this->withHeaders(['X-Netbill-Tls-Secret' => 'tls-secret'])->getJson('https://platform.test/api/internal/tls/allowed?domain='.$this->host)->assertStatus(200)->assertJson(['allowed' => true]);
        $this->withHeaders(['X-Netbill-Tls-Secret' => 'tls-secret'])->getJson('https://platform.test/api/internal/tls/allowed?domain=wifi.rival.test')->assertStatus(404);
        $this->flushHeaders();   // withHeaders() stays in force for the rest of the test
        $this->getJson('https://platform.test/api/internal/tls/allowed?domain='.$this->host)->assertStatus(403);
    }

    // ------------------------------------------------------------------ reseller console

    public function test_a_reseller_lists_adds_binds_and_removes_domains(): void
    {
        $list = $this->as($this->ownerToken)->getJson('https://platform.test/api/reseller/custom-domains')->assertStatus(200)
            ->assertJsonStructure(['rows' => [['id', 'domain', 'verification_token', 'verified_at', 'ssl_status', 'dns_status', 'primary', 'sales_point_id']], 'cname_target', 'portal_options', 'access', 'max']);
        self::assertSame('platform.test', $list->json('cname_target'));
        self::assertTrue($list->json('access.allowed'));
        self::assertCount(2, $list->json('portal_options'));

        $added = $this->as($this->ownerToken)->postJson('https://platform.test/api/reseller/custom-domains', ['domain' => 'Shop.Kahawa.test', 'sales_point_id' => $this->secondPoint])
            ->assertStatus(201)->assertJson(['domain' => 'shop.kahawa.test', 'primary' => false, 'cname_target' => 'platform.test']);
        $id = (int) $added->json('id');

        $this->as($this->ownerToken)->postJson('https://platform.test/api/reseller/custom-domains', ['domain' => 'platform.test'])->assertStatus(422);
        $this->as($this->ownerToken)->postJson('https://platform.test/api/reseller/custom-domains', ['domain' => 'shop.platform.test'])->assertStatus(422);
        $this->as($this->ownerToken)->postJson('https://platform.test/api/reseller/custom-domains', ['domain' => $this->host])->assertStatus(422);
        $this->as($this->ownerToken)->postJson('https://platform.test/api/reseller/custom-domains', ['domain' => 'x.kahawa.test', 'sales_point_id' => $this->otherPoint])->assertStatus(422);
        $this->as($this->ownerToken)->postJson('https://platform.test/api/reseller/custom-domains', ['domain' => 'not a domain'])->assertStatus(422);

        $this->as($this->ownerToken)->putJson('https://platform.test/api/reseller/custom-domains/'.$id, ['sales_point_id' => $this->point])->assertStatus(200)->assertJson(['sales_point_id' => $this->point]);
        $this->as($this->ownerToken)->putJson('https://platform.test/api/reseller/custom-domains/'.$id, ['sales_point_id' => $this->otherPoint])->assertStatus(422);
        $this->as($this->ownerToken)->postJson('https://platform.test/api/reseller/custom-domains/'.$id.'/primary')->assertStatus(200)->assertJson(['primary' => true]);
        self::assertSame(1, (int) DB::table('custom_domains')->where('id', $id)->value('primary'));
        self::assertSame(0, (int) DB::table('custom_domains')->where('id', $this->domainId)->value('primary'));

        // a domain of another reseller is invisible and cannot be changed
        $this->as($this->otherToken)->deleteJson('https://platform.test/api/reseller/custom-domains/'.$this->domainId)->assertStatus(404);
        $this->as($this->otherToken)->putJson('https://platform.test/api/reseller/custom-domains/'.$this->domainId, ['sales_point_id' => null])->assertStatus(404);
        $this->as($this->ownerToken)->deleteJson('https://platform.test/api/reseller/custom-domains/'.$this->domainId)->assertStatus(200);
        $this->as($this->ownerToken)->deleteJson('https://platform.test/api/reseller/custom-domains/'.$this->domainId)->assertStatus(404);

        $this->as($this->ownerToken)->deleteJson('https://platform.test/api/reseller/custom-domains/'.$id)->assertStatus(200);
        self::assertNull(DB::table('custom_domains')->where('id', $id)->first());
    }

    public function test_verification_needs_the_txt_record_and_a_check_needs_verification(): void
    {
        $id = (int) $this->as($this->ownerToken)->postJson('https://platform.test/api/reseller/custom-domains', ['domain' => 'new.kahawa.test'])->assertStatus(201)->json('id');
        // nothing is published for this name, so the TXT lookup finds nothing
        $this->as($this->ownerToken)->postJson('https://platform.test/api/reseller/custom-domains/'.$id.'/verify')->assertStatus(200)->assertJson(['verified' => false]);
        $this->as($this->ownerToken)->postJson('https://platform.test/api/reseller/custom-domains/'.$id.'/check')->assertStatus(409);
        $this->get('http://new.kahawa.test/')->assertStatus(404)->assertSee('not connected yet');
        $this->as($this->ownerToken)->postJson('https://platform.test/api/reseller/custom-domains/'.$this->domainId.'/verify')->assertStatus(200)->assertJson(['verified' => false])->assertJsonPath('probe', null);
    }

    public function test_the_plan_decides_whether_a_domain_can_be_attached(): void
    {
        $this->as($this->otherToken)->getJson('https://platform.test/api/reseller/custom-domains')->assertStatus(200)->assertJsonPath('access.allowed', false);
        $this->as($this->otherToken)->postJson('https://platform.test/api/reseller/custom-domains', ['domain' => 'wifi.rival.test'])->assertStatus(403);
        // a plan without an explicit flag falls back to the plan code
        DB::table('platform_plans')->where('code', 'growth')->update(['limits' => json_encode(['clients' => 5000])]);
        $this->as($this->ownerToken)->getJson('https://platform.test/api/reseller/custom-domains')->assertStatus(200)->assertJsonPath('access.allowed', true);
        DB::table('platform_plans')->where('code', 'growth')->update(['limits' => json_encode(['custom_domain' => false])]);
        $this->as($this->ownerToken)->postJson('https://platform.test/api/reseller/custom-domains', ['domain' => 'more.kahawa.test'])->assertStatus(403);
    }

    public function test_the_number_of_domains_is_capped(): void
    {
        config(['custom_domains.max_per_reseller' => 1]);
        $this->as($this->ownerToken)->postJson('https://platform.test/api/reseller/custom-domains', ['domain' => 'second.kahawa.test'])->assertStatus(422);
    }

    // ------------------------------------------------------------------ platform administrator

    public function test_the_administrator_sees_every_domain_and_can_suspend_it(): void
    {
        $this->as($this->ownerToken)->getJson('https://platform.test/api/admin/custom-domains')->assertStatus(403);

        $this->as($this->adminToken)->getJson('https://platform.test/api/admin/custom-domains')->assertStatus(200)
            ->assertJsonPath('summary.total', 1)->assertJsonPath('summary.live', 1)
            ->assertJsonPath('rows.0.reseller_name', 'Kahawa WiFi')->assertJsonPath('rows.0.portal_slug', 'kahawa-stage');

        $this->as($this->adminToken)->postJson('https://platform.test/api/admin/custom-domains/'.$this->domainId.'/suspend')->assertStatus(200)->assertJson(['suspended' => true]);
        $this->get('http://'.$this->host.'/')->assertStatus(404)->assertSee('suspended');
        $this->as($this->adminToken)->postJson('https://platform.test/api/admin/custom-domains/'.$this->domainId.'/resume')->assertStatus(200)->assertJson(['suspended' => false]);
        $this->get('http://'.$this->host.'/')->assertStatus(200);
    }

    public function test_the_resolver_reports_why_a_domain_is_not_live(): void
    {
        $tenant = CustomDomain::resolve($this->host);
        self::assertSame('kahawa-stage', $tenant['sales_point']['slug']);
        self::assertSame('Kahawa Mtaani', $tenant['brand']['business_name']);
        self::assertFalse($tenant['white_label']);
        self::assertNull(CustomDomain::resolve('www.'.$this->host));
        self::assertNull(CustomDomain::resolve('platform.test'));
        self::assertNull(CustomDomain::resolve(''));
        self::assertNull(CustomDomain::pending('nothing.test'));
        DB::table('custom_domains')->insert(['reseller_id' => $this->other, 'domain' => 'new.kahawa.test', 'verification_token' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        self::assertSame('unverified', CustomDomain::pending('new.kahawa.test')['state']);
    }
}
