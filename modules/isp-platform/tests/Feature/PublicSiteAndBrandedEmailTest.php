<?php

namespace Tests\Feature;

use App\Mail\PasswordResetMail;
use App\Services\Platform\BrandedEmail;
use App\Services\Platform\PlatformSettings;
use App\Support\PublicPageCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class PublicSiteAndBrandedEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PlatformSettings::flush();
    }

    public function test_homepage_uses_the_admin_configured_brand_in_its_process_steps(): void
    {
        PlatformSettings::put('brand', ['name' => 'Zuri Networks']);
        $this->get('/')->assertOk()->assertSee('HOW ZURI NETWORKS WORKS');
    }

    public function test_public_whatsapp_widget_falls_back_to_the_site_phone_when_no_whatsapp_number_is_saved(): void
    {
        PlatformSettings::put('brand', ['name' => 'Zuri Networks']);
        PlatformSettings::put('contact', [
            'phone' => '0712 345 678',
            'whatsapp' => '',
        ]);

        foreach (['/', '/contact', '/blog', '/shop', '/shop/cart', '/shop/checkout'] as $path) {
            $response = $this->get($path)->assertOk();
            $html = (string)$response->getContent();
            self::assertStringContainsString('class="whatsapp-float"', $html, "GET {$path} should render the floating chat widget.");
            self::assertStringContainsString(
                'href="https://wa.me/254712345678?text=Hello%20Zuri%20Networks"',
                $html,
                "GET {$path} should use the configured business phone when its WhatsApp value is blank."
            );
        }
    }

    private function adminToken(): string
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Site administrator',
            'email' => 'site-admin@example.test',
            'role' => 'main_admin',
            'password' => Hash::make('correct-horse-battery'),
            'verified_at' => now(),
            'two_factor_enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return \App\Models\User::findOrFail($id)->createToken('site-tests')->plainTextToken;
    }

    public function test_admin_can_create_publish_and_manage_safe_seo_rich_content(): void
    {
        $token = $this->adminToken();
        $this->withToken($token)->getJson('/api/admin/records/site-pages')
            ->assertOk()
            ->assertJsonPath('fields.content.rich', true)
            ->assertJsonPath('fields.image_url.type', 'image')
            ->assertJsonPath('fields.seo_image_url.type', 'image')
            ->assertJsonPath('fields.seo_keywords.type', 'text')
            ->assertJsonPath('fields.editorial_reviewed.type', 'boolean')
            ->assertJsonPath('pagination.per_page', PublicPageCatalog::ADMIN_PAGE_SIZE);

        $this->withToken($token)->postJson('/api/admin/records/site-pages', [
            'slug' => 'login', 'title' => 'Reserved path', 'content' => 'Not allowed',
        ])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/admin/records/site-pages', [
            'slug' => 'unsafe-image', 'title' => 'Unsafe image', 'content' => 'Text', 'image_url' => 'javascript:alert(1)',
        ])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/admin/records/site-pages', [
            'slug' => 'external-image-url', 'title' => 'External image URL', 'content' => 'Text', 'image_url' => 'https://images.example.test/cover.jpg',
        ])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/admin/records/site-pages', [
            'slug' => 'invalid-sort', 'title' => 'Out of range', 'content' => 'Text', 'sort_order' => 1001,
        ])->assertUnprocessable();

        $created = $this->withToken($token)->postJson('/api/admin/records/site-pages', [
            'slug' => 'network-guides',
            'title' => 'Network Guides',
            'nav_label' => 'Guides',
            'summary' => 'Practical network advice.',
            'content' => '<h2>Safe article</h2><script>alert(1)</script><img src="https://images.example.test/inline.jpg" onerror="alert(2)"><a href="javascript:alert(3)">unsafe link</a>',
            'seo_title' => 'Network Guides | Zuri Networks',
            'seo_description' => 'Tips for reliable hotspot billing.',
            'seo_keywords' => 'Kenya networking, hotspot billing, routers',
            'canonical_url' => 'https://www.zuri.example/network-guides',
            'show_in_nav' => true,
        ])->assertCreated()->assertJsonPath('row.published', false);

        $id = (int)$created->json('id');
        $stored = (string)DB::table('site_pages')->where('id', $id)->value('content');
        self::assertStringNotContainsString('<script', strtolower($stored));
        self::assertStringNotContainsString('onerror', strtolower($stored));
        self::assertStringNotContainsString('javascript:', strtolower($stored));

        $this->withToken($token)->patchJson('/api/admin/records/site-pages/'.$id.'/toggle', ['field' => 'published'])
            ->assertOk()->assertJsonPath('published', true);
        self::assertNotNull(DB::table('site_pages')->where('id', $id)->value('published_at'));

        $page = $this->get('/network-guides')->assertOk();
        $html = (string)$page->getContent();
        self::assertStringContainsString('<title>Network Guides | Zuri Networks</title>', $html, 'Published CMS pages use their SEO title.');
        self::assertStringContainsString('name="description" content="Tips for reliable hotspot billing."', $html, 'Published CMS pages emit their SEO description.');
        self::assertStringContainsString('name="keywords" content="Kenya networking, hotspot billing, routers"', $html, 'Published CMS pages emit their SEO keywords.');
        self::assertStringContainsString('https://www.zuri.example/network-guides', $html, 'The canonical URL is retained in page metadata.');
        self::assertStringContainsString('/og/cms/network-guides.svg', $html, 'Published CMS pages use generated social artwork.');
        self::assertStringContainsString('Safe article', $html, 'Sanitized article text remains visible.');
        self::assertStringNotContainsString('<script>alert(1)</script>', strtolower($html), 'CMS scripts are removed before public rendering.');
        self::assertStringContainsString('href="/network-guides">Guides</a>', $html, 'The published page appears in public navigation.');
        self::assertStringContainsString("img-src 'self' data: https:;", (string)$page->headers->get('Content-Security-Policy'), 'CMS pages allow images from approved HTTPS sources.');

        DB::table('site_pages')->insert([
            'slug' => 'first-blog', 'title' => 'A useful guide', 'summary' => 'An editorial summary.',
            'content' => '<p>Blog story</p><script>alert(9)</script>', 'image_url' => 'https://images.example.test/blog.jpg',
            'seo_title' => 'A useful guide | Zuri Networks', 'seo_description' => 'A search description.',
            'seo_image_url' => 'https://images.example.test/blog-share.jpg', 'category' => 'Routers & Wi-Fi', 'is_blog_post' => true,
            'published' => true, 'published_at' => now(), 'sort_order' => 10,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('site_pages')->insert([
            'slug' => 'draft-story', 'title' => 'Unpublished draft', 'content' => '<p>Private draft</p>',
            'is_blog_post' => true, 'published' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('site_pages')->insert([
            'slug' => 'routing-blog-guide', 'title' => 'Routing blog guide', 'summary' => 'A routing test guide.',
            'content' => '<p>Check the selected route and return path.</p>', 'category' => 'Routing & Networks',
            'is_blog_post' => true, 'published' => true, 'published_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $blog = $this->get('/blog')->assertOk();
        self::assertStringContainsString('A useful guide', (string)$blog->getContent());
        self::assertStringContainsString('https://images.example.test/blog.jpg', (string)$blog->getContent());
        self::assertStringNotContainsString('Unpublished draft', (string)$blog->getContent());

        $article = $this->get('/blog/first-blog')->assertOk();
        self::assertStringContainsString('<title>A useful guide | Zuri Networks</title>', (string)$article->getContent());
        self::assertStringContainsString('An editorial summary.', (string)$article->getContent());
        self::assertStringContainsString('/og/cms/first-blog.svg', (string)$article->getContent());
        self::assertStringNotContainsString('<script>alert(9)</script>', strtolower((string)$article->getContent()));

        $this->get('/draft-story')->assertNotFound();
        DB::table('kb_articles')->insert([
            'slug' => 'router-setup-guide', 'title' => 'Router setup guide', 'body' => 'A public setup guide.',
            'category' => 'networking', 'audience' => 'public', 'published' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $sitemapIndex = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $sitemapIndex->assertSee('<sitemapindex', false)->assertSee('/sitemap/core.xml')
            ->assertSee('/sitemap/pages/1.xml')->assertSee('/sitemap/kb/1.xml');
        $this->get('/sitemap/core.xml')->assertOk()->assertSee('/services/hotspot-billing')->assertSee('/privacy-center');
        $this->get('/sitemap/pages/1.xml')->assertOk()->assertSee('/network-guides')->assertSee('/blog/first-blog')
            ->assertSee('/blog/routing-blog-guide')->assertDontSee('draft-story');
        $this->get('/sitemap/kb/1.xml')->assertOk()->assertSee('/kb/router-setup-guide');
        $this->get('/sitemap')->assertOk()->assertSee('Sitemap')->assertSee('Router setup guide')->assertSee('XML sitemap');
        $this->get('/feed.xml')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8')
            ->assertSee('A useful guide')->assertDontSee('draft-story')->assertDontSee('<script>alert(9)</script>');
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap:')->assertSee('/sitemap.xml')->assertSee('Disallow: /api/');
        self::assertSame(1_000_000, PublicPageCatalog::BLOG_TARGET);
        self::assertSame(1_050_000, PublicPageCatalog::MAX_RECORDS);
        $wifiOg = $this->get('/og/cms/first-blog.svg')->assertOk()->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8');
        $routingOg = $this->get('/og/cms/routing-blog-guide.svg')->assertOk()->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8');
        self::assertStringContainsString('RemitOva.co.ke', (string) $wifiOg->getContent());
        self::assertStringContainsString('data-topic-art="wifi"', (string) $wifiOg->getContent());
        self::assertStringContainsString('data-topic-art="routing"', (string) $routingOg->getContent());
        self::assertNotSame($wifiOg->getContent(), $routingOg->getContent(), 'Each post gets its own slug-seeded, topic-related OG artwork.');
    }

    public function test_the_admin_can_create_pages_and_posts_beyond_the_old_twenty_record_cap(): void
    {
        $token = $this->adminToken();
        $rows = [];
        for ($i = 1; $i <= 25; $i++) {
            $rows[] = [
                'slug' => 'expanded-cms-page-'.$i, 'title' => 'Page '.$i, 'content' => 'Draft',
                'published' => false, 'is_blog_post' => false, 'sort_order' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ];
        }
        DB::table('site_pages')->insert($rows);

        $this->withToken($token)->postJson('/api/admin/records/site-pages', [
            'slug' => 'one-more-page', 'title' => 'Extra page', 'content' => 'Draft',
            'seo_keywords' => 'Kenya, networking, router troubleshooting',
        ])->assertCreated()->assertJsonPath('row.seo_keywords', 'Kenya, networking, router troubleshooting');
        self::assertSame(26, DB::table('site_pages')->count());
    }

    public function test_admin_email_preview_uses_database_branding_and_signed_unsubscribe_preference(): void
    {
        $this->getJson('/api/admin/email-template/preview')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $token = $this->adminToken();
        PlatformSettings::put('brand', ['name' => 'Zuri Networks', 'legal_name' => 'Zuri Networks Limited', 'tagline' => 'Networks made simple']);
        PlatformSettings::put('contact', [
            'phone' => '+254 711 222 333', 'support_email' => 'help@zuri.example',
            'address' => 'Westlands, Nairobi', 'hours' => 'Weekdays, 8am–5pm EAT',
        ]);
        $this->withToken($token)->putJson('/api/admin/settings/email_branding', [
            'website_url' => 'javascript:alert(1)', 'accent_color' => 'orange',
        ])->assertUnprocessable();
        $this->withToken($token)->putJson('/api/admin/settings/email_branding', [
            'website_url' => 'https://www.zuri.example',
            'accent_color' => '#123456',
            'footer_note' => 'A service note controlled by the administrator.',
            'footer_links' => [['Legal notices', '/legal']],
            'unsubscribe_enabled' => true,
            'unsubscribe_label' => 'Stop these emails',
        ])->assertOk()->assertJsonPath('settings.email_branding.website_url', 'https://www.zuri.example');

        $message = (new \Symfony\Component\Mime\Email())->to('reader@example.test')->text('Safe plain body.');
        BrandedEmail::decorate($message);
        $decorated = (string)$message->getHtmlBody();
        self::assertStringContainsString('data-remitova-email-layout="1"', $decorated);
        self::assertStringContainsString('data-remitova-footer-contact="stacked"', $decorated);
        foreach (['Phone', 'Support', 'Office', 'Hours', 'Website', 'Links'] as $label) {
            self::assertStringContainsString($label, $decorated);
        }
        self::assertStringContainsString('Safe plain body.', $decorated);
        self::assertStringContainsString('color:#123456', $decorated, 'The shared layout uses the configured accent colour for its footer labels.');
        self::assertStringContainsString('Stop these emails', (string)$message->getTextBody());

        $response = $this->withToken($token)->getJson('/api/admin/email-template/preview?recipient=reader%40example.test')->assertOk();
        $html = (string)$response->json('html');
        self::assertStringContainsString('data-remitova-email-layout="1"', $html, 'The preview uses the shared branded email layout.');
        self::assertStringContainsString('Zuri Networks', $html, 'The preview uses the database-configured brand.');
        self::assertStringContainsString('https://www.zuri.example/branding/site-logo', $html, 'The email logo uses the configured public host.');
        self::assertStringContainsString('+254 711 222 333', $html, 'The preview includes the configured phone number.');
        self::assertStringContainsString('help@zuri.example', $html, 'The preview includes the configured support e-mail.');
        self::assertStringContainsString('Westlands, Nairobi', $html, 'The preview includes the configured office address.');
        self::assertStringContainsString('https://www.zuri.example/legal', $html, 'Relative footer links use the configured public host.');
        self::assertStringContainsString('background:#123456', $html, 'The preview uses the configured accent colour.');
        self::assertStringContainsString('Stop these emails', $html, 'The preview uses the configured unsubscribe label.');
        self::assertStringNotContainsString('reader@example.test', $html, 'The unsubscribe URL must not reveal the recipient address.');

        preg_match('~href="(https://www\.zuri\.example/email/unsubscribe/[^\"]+)"[^>]*>Stop these emails~', $html, $matches);
        self::assertNotEmpty($matches[1] ?? null, 'The preview includes a secure unsubscribe link.');
        $unsubscribeUrl = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $relativeUrl = (string)parse_url($unsubscribeUrl, PHP_URL_PATH).'?'.(string)parse_url($unsubscribeUrl, PHP_URL_QUERY);
        $this->get($relativeUrl)->assertOk()->assertSee('Confirm that you want to unsubscribe');
        $this->post($relativeUrl)->assertOk()->assertSee('has been unsubscribed');
        self::assertDatabaseHas('email_unsubscribes', ['email_hash' => hash('sha256', 'reader@example.test')]);
    }

    public function test_forgot_password_sends_reset_link_to_the_admin_configured_public_url(): void
    {
        $email = 'verified@example.test';
        DB::table('users')->insert([
            'name' => 'Verified user', 'email' => $email, 'role' => 'reseller',
            'password' => Hash::make('old-correct-horse-battery'), 'verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        PlatformSettings::put('email_branding', ['website_url' => 'https://account.example.test']);
        Mail::fake();

        $this->postJson('/api/password/forgot', ['email' => strtoupper($email)])
            ->assertAccepted()
            ->assertJsonPath('message', 'If a verified account exists for that email, password reset instructions will be sent.');

        Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use ($email): bool {
            self::assertTrue($mail->hasTo($email));
            self::assertStringStartsWith('https://account.example.test/reset-password?', $mail->resetUrl);
            parse_str((string)parse_url($mail->resetUrl, PHP_URL_QUERY), $query);
            self::assertSame($email, $query['email'] ?? null);
            $storedHash = (string)DB::table('password_reset_tokens')->where('email', $email)->value('token');
            self::assertNotSame('', $storedHash);
            self::assertSame($storedHash, hash('sha256', (string)($query['token'] ?? '')));
            return true;
        });
    }

    public function test_failed_reset_email_delivery_does_not_leave_a_live_token(): void
    {
        $email = 'mail-failure@example.test';
        DB::table('users')->insert([
            'name' => 'Mail failure user', 'email' => $email, 'role' => 'reseller',
            'password' => Hash::make('old-correct-horse-battery'), 'verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Mail::shouldReceive('to')->once()->with($email)->andReturn(new class {
            public function send(PasswordResetMail $mail): void
            {
                throw new \RuntimeException('SMTP is unavailable in the test.');
            }
        });

        $this->postJson('/api/password/forgot', ['email' => $email])->assertAccepted();
        self::assertDatabaseMissing('password_reset_tokens', ['email' => $email]);
    }

    public function test_password_reset_is_single_use_revokes_sessions_and_clears_mfa_challenges(): void
    {
        config(['services.password_breach_check' => false]);
        $email = 'reset-owner@example.test';
        $userId = DB::table('users')->insertGetId([
            'name' => 'Reset owner', 'email' => $email, 'role' => 'reseller',
            'password' => Hash::make('old-correct-horse-battery'), 'verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = \App\Models\User::findOrFail($userId);
        $user->createToken('old-browser');
        $user->createToken('old-phone');
        $rawToken = bin2hex(random_bytes(32));
        DB::table('password_reset_tokens')->insert(['email' => $email, 'token' => hash('sha256', $rawToken), 'created_at' => now()]);
        DB::table('mfa_challenges')->insert([
            'user_id' => $userId, 'challenge_hash' => hash('sha256', 'old-challenge'),
            'attempts' => 0, 'expires_at' => now()->addMinutes(5), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $payload = ['email' => $email, 'token' => $rawToken, 'password' => 'new-strong-wifi-password-2026', 'password_confirmation' => 'new-strong-wifi-password-2026'];
        $this->postJson('/api/password/reset', $payload)->assertOk()->assertJson(['reset' => true]);

        $this->assertTrue(Hash::check($payload['password'], (string)DB::table('users')->where('id', $userId)->value('password')));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $email]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_type' => \App\Models\User::class, 'tokenable_id' => $userId]);
        $this->assertDatabaseMissing('mfa_challenges', ['user_id' => $userId]);
        $this->postJson('/api/password/reset', $payload)->assertStatus(422);
    }
}
