<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */

namespace Tests\Feature;

use App\Models\BlogPost;
use App\Models\SocialAutopostAccount;
use App\Models\SocialAutopostLog;
use App\Models\SocialAutopostSetting;
use App\Models\User;
use App\Services\SocialAutopostDispatcher;
use App\Services\SocialAutopostService;
use App\Support\SocialPlatformCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Pr53BlogSocialAutopostTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): User
    {
        return User::query()->create([
            'tenant_id' => 1,
            'name' => 'Social Admin',
            'email' => 'social.admin@example.com',
            'phone' => '+254711000530',
            'role' => 'admin',
            'is_verified' => true,
            'password' => Hash::make('AdminSecret!2026'),
        ]);
    }

    private function makeUniquePost(User $author, int $index, string $category = 'Technology Guides', bool $published = true): BlogPost
    {
        $topics = [
            'Choosing a Secure Cloud Hosting Plan for a Growing Team',
            'Software Delivery Planning for a Customer Portal MVP',
            'Practical Cybersecurity Controls for a Small Business',
            'Designing a Reliable Backup and Disaster Recovery Plan',
            'Modernizing Business Workflows with API Integrations',
            'A Guide to Managed IT Support and Service SLAs',
            'Building a Mobile App with a Maintainable Architecture',
            'Website Performance and Accessibility Improvements for SMEs',
        ];
        $title = ($topics[$index % count($topics)])." #{$index}";
        $body = "<p>Article number {$index} examines {$title} through practical service scope, operational requirements, security controls, and delivery milestones for team {$index}.</p>"
            ."<p>Implementation guidance for entry {$index} covers identity and access management, monitoring, backup validation, change control, and support expectations tailored to {$category}.</p>"
            ."<p>Technology teams comparing options for batch record {$index} should document current systems, user needs, data handling requirements, and acceptance criteria before approving a project plan.</p>";

        return BlogPost::query()->create([
            'tenant_id' => 1,
            'author_id' => $author->id,
            'title' => $title,
            'slug' => "unique-autopost-guide-{$index}-".substr(md5($title), 0, 6),
            'category' => $category,
            'category_slug' => \Illuminate\Support\Str::slug($category),
            'excerpt' => "Practical technology guide #{$index} covering {$title}.",
            'content' => $body,
            'tags' => ['technology', "guide{$index}", 'IT services'],
            'featured_image' => '/images/remitova/service-default.svg',
            'og_image' => "/og/blog/unique-autopost-guide-{$index}.jpg",
            'is_published' => $published,
            'published_at' => $published ? now()->subMinutes($index) : null,
            'reading_time_minutes' => 4,
        ]);
    }

    public function test_catalog_exposes_at_least_20_well_formed_social_platforms(): void
    {
        $all = SocialPlatformCatalog::all();
        $this->assertGreaterThanOrEqual(20, count($all));
        $this->assertSame(28, count($all));

        foreach (['facebook', 'tumblr', 'instagram', 'threads', 'twitter', 'linkedin', 'pinterest', 'reddit', 'telegram', 'discord', 'slack', 'bluesky', 'mastodon', 'devto', 'hashnode', 'wordpress', 'ghost', 'medium', 'blogger', 'raindrop', 'whatsapp_channel', 'vk', 'tiktok', 'google_business', 'make', 'zapier', 'ifttt', 'pabbly_n8n'] as $required) {
            $this->assertArrayHasKey($required, $all, "Missing platform: {$required}");
        }

        foreach ($all as $slug => $meta) {
            $this->assertSame($slug, $meta['slug']);
            $this->assertNotEmpty($meta['name']);
            $this->assertNotEmpty($meta['summary']);
            $this->assertNotEmpty($meta['easy_steps'], "Missing setup steps for {$slug}");
            $this->assertGreaterThan(0, (int) $meta['recommended_daily']);
            $this->assertGreaterThanOrEqual(280, (int) $meta['max_chars']);
            $this->assertTrue((bool) $meta['supports_webhook_bridge']);
        }
    }

    public function test_admin_hub_loads_encrypts_secrets_preserves_blank_secrets_and_never_leaks_plaintext(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get(route('admin.blog.social-autopost.index'))
            ->assertOk()
            ->assertSee('Blog Social Autopost')
            ->assertSee('Facebook')
            ->assertSee('Tumblr')
            ->assertSee('Telegram')
            ->assertSee('Bluesky')
            ->assertSee('Make.com')
            ->assertSee('/blog/feed.xml')
            ->assertSee('/blog/feed.json');

        $rawToken = 'EAAG_SUPER_SECRET_META_TOKEN_987654321';
        $this->actingAs($admin)
            ->post(route('admin.blog.social-autopost.accounts.store'), [
                'platform' => 'facebook',
                'label' => 'Voitures Official Page',
                'connection_mode' => 'native_api',
                'max_posts_per_day' => 4,
                'max_posts_per_run' => 2,
                'min_interval_minutes' => 15,
                'is_enabled' => '1',
                'auto_post_new_blogs' => '1',
                'include_image' => '1',
                'public' => ['page_id' => '109876543210'],
                'secrets' => ['access_token' => $rawToken],
            ])
            ->assertRedirect(route('admin.blog.social-autopost.index'));

        $account = SocialAutopostAccount::query()->where('platform', 'facebook')->firstOrFail();
        $this->assertNotSame($rawToken, $account->credentials_encrypted);
        $this->assertStringNotContainsString($rawToken, (string) $account->credentials_encrypted);
        $this->assertSame($rawToken, $account->credential('access_token'));
        $this->assertTrue($account->isReadyToDispatch());

        // Re-save leaving secret blank -> preserves saved encrypted token
        $this->actingAs($admin)
            ->post(route('admin.blog.social-autopost.accounts.store'), [
                'account_id' => $account->id,
                'platform' => 'facebook',
                'label' => 'Voitures Updated Page',
                'connection_mode' => 'native_api',
                'max_posts_per_day' => 7,
                'max_posts_per_run' => 3,
                'min_interval_minutes' => 20,
                'is_enabled' => '1',
                'auto_post_new_blogs' => '1',
                'include_image' => '1',
                'public' => ['page_id' => '109876543210'],
                'secrets' => ['access_token' => ''],
            ])
            ->assertRedirect(route('admin.blog.social-autopost.index'));

        $account->refresh();
        $this->assertSame(7, $account->max_posts_per_day);
        $this->assertSame($rawToken, $account->credential('access_token'));

        // Rendered HTML NEVER exposes raw token, only masked tail
        $page = $this->actingAs($admin)->get(route('admin.blog.social-autopost.index'));
        $page->assertOk();
        $page->assertDontSee($rawToken);
        $page->assertSee('4321');
    }

    public function test_ssrf_guard_blocks_insecure_or_internal_urls(): void
    {
        $badUrls = [
            'http://example.com/hook',
            'ftp://example.com/file',
            'https://localhost/webhook',
            'https://127.0.0.1/webhook',
            'https://169.254.169.254/latest/meta-data/',
            'https://10.0.0.5/internal',
            'https://192.168.1.10/admin',
            'https://user:pass@hook.make.com/abc',
            'https://metadata.google.internal/computeMetadata',
        ];
        foreach ($badUrls as $u) {
            $res = SocialAutopostDispatcher::validateOutboundUrl($u);
            $this->assertFalse($res['ok'], "Expected SSRF rejection for {$u}");
        }

        $this->assertTrue(SocialAutopostDispatcher::validateOutboundUrl('https://hook.eu2.make.com/abc123')['ok']);
        $this->assertTrue(SocialAutopostDispatcher::validateOutboundUrl('https://discord.com/api/webhooks/123/xyz')['ok']);

        $admin = $this->makeAdmin();
        $this->actingAs($admin)
            ->post(route('admin.blog.social-autopost.accounts.store'), [
                'platform' => 'make',
                'label' => 'Evil Hook',
                'connection_mode' => 'webhook_bridge',
                'max_posts_per_day' => 5,
                'max_posts_per_run' => 2,
                'min_interval_minutes' => 0,
                'secrets' => ['bridge_webhook_url' => 'https://169.254.169.254/steal'],
            ])
            ->assertSessionHas('error');

        $this->assertSame(0, SocialAutopostAccount::query()->count());
    }

    public function test_exact_daily_quota_global_quota_cooldown_and_bulk_queue_cap_are_enforced(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['id' => '109_999001'], 200),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 42]], 200),
        ]);

        $admin = $this->makeAdmin();
        $settings = SocialAutopostSetting::forTenant(1);
        $settings->update([
            'is_enabled' => true,
            'auto_queue_on_publish' => true,
            'auto_queue_on_bulk_generate' => true,
            'bulk_queue_limit' => 3,
            'posts_per_run' => 20,
            'daily_global_limit' => 3,
            'min_interval_minutes' => 30,
        ]);

        $fb = SocialAutopostAccount::query()->create([
            'tenant_id' => 1,
            'platform' => 'facebook',
            'label' => 'FB Page',
            'connection_mode' => 'native_api',
            'is_enabled' => true,
            'auto_post_new_blogs' => true,
            'max_posts_per_day' => 2,
            'max_posts_per_run' => 5,
            'min_interval_minutes' => 60,
            'public_config' => ['page_id' => '1098765'],
        ]);
        $fb->mergeCredentials(['access_token' => 'fb_tok_123']);
        $fb->save();

        $tg = SocialAutopostAccount::query()->create([
            'tenant_id' => 1,
            'platform' => 'telegram',
            'label' => 'TG Channel',
            'connection_mode' => 'native_api',
            'is_enabled' => true,
            'auto_post_new_blogs' => true,
            'max_posts_per_day' => 10,
            'max_posts_per_run' => 5,
            'min_interval_minutes' => 0,
            'public_config' => ['chat_id' => '@remitova'],
        ]);
        $tg->mergeCredentials(['bot_token' => '123:ABC']);
        $tg->save();

        for ($i = 1; $i <= 5; $i++) {
            $this->makeUniquePost($admin, $i);
        }

        $service = app(SocialAutopostService::class);
        // Queue exact 4 latest unposted blogs across both accounts (8 jobs total)
        $q = $service->queueLatestUnposted(4, tenantId: 1);
        $this->assertSame(4, $q['blogs_picked']);
        $this->assertSame(8, $q['queued']);

        // Run queue: FB daily cap = 2, global daily cap = 3 -> exact 3 sent, 5 deferred!
        $run = $service->runQueue(tenantId: 1);
        $this->assertSame(3, $run['sent']);
        $this->assertSame(0, $run['failed']);
        $this->assertSame(5, $run['deferred_quota']);
        $this->assertLessThanOrEqual(2, $fb->fresh()->effectiveSentToday());

        // Raising global cap to 20 -> FB is STILL locked at 2/2 daily cap AND cooling down!
        $settings->update(['daily_global_limit' => 20]);
        $fb->update(['max_posts_per_day' => 5]); // raise daily cap, keep 60-min cooldown active
        $run2 = $service->runQueue(platformFilter: 'facebook', tenantId: 1, ignoreCooldown: false);
        $this->assertSame(0, $run2['sent']);
        $this->assertGreaterThan(0, $run2['deferred_cooldown']);

        // Bulk legacy article generation is intentionally disabled after the IT-services migration.
        // The retired endpoint must not create posts or queue legacy automotive content.
        SocialAutopostLog::query()->delete();
        $postsBefore = BlogPost::query()->count();
        $this->actingAs($admin)
            ->post(route('admin.blog.generate-bulk'), [
                'count' => 10,
                'offset' => 300,
            ])
            ->assertRedirect(route('admin.blog.index'))
            ->assertSessionHas('error');

        $this->assertSame($postsBefore, BlogPost::query()->count());
        $this->assertSame(0, SocialAutopostLog::query()->where('status', 'queued')->count());
    }

    public function test_duplicate_blocked_draft_is_never_autoposted(): void
    {
        $admin = $this->makeAdmin();
        $settings = SocialAutopostSetting::forTenant(1);
        $settings->update(['is_enabled' => true, 'auto_queue_on_publish' => true]);

        $tg = SocialAutopostAccount::query()->create([
            'tenant_id' => 1,
            'platform' => 'telegram',
            'label' => 'TG Channel',
            'connection_mode' => 'native_api',
            'is_enabled' => true,
            'auto_post_new_blogs' => true,
            'max_posts_per_day' => 10,
            'public_config' => ['chat_id' => '@remitova'],
        ]);
        $tg->mergeCredentials(['bot_token' => '123:ABC']);
        $tg->save();

        $orig = $this->makeUniquePost($admin, 1);
        $dupDraft = BlogPost::query()->create([
            'tenant_id' => 1,
            'author_id' => $admin->id,
            'title' => $orig->title.' Copy',
            'slug' => 'dup-copy-post',
            'category' => 'Technology Guides',
            'excerpt' => $orig->excerpt,
            'content' => $orig->content, // exact duplicate -> auto-downgraded to draft by BlogPost::saving!
            'is_published' => true,
            'published_at' => now(),
        ]);

        $this->assertFalse($dupDraft->is_published);
        $this->assertSame($orig->id, $dupDraft->duplicate_of_id);

        $res = app(SocialAutopostService::class)->handleSingleBlogPublished($dupDraft, true);
        $this->assertSame(0, $res['queued']);
        $this->assertSame(0, SocialAutopostLog::query()->where('blog_post_id', $dupDraft->id)->count());
    }

    public function test_legacy_account_captions_and_hashtags_are_neutralized_before_social_dispatch(): void
    {
        $post = new BlogPost([
            'title' => 'Practical Cloud Security for Small Teams',
            'slug' => 'practical-cloud-security-small-teams',
            'category' => 'Technology Guides',
            'excerpt' => 'A practical guide to cloud access controls and recovery planning.',
            'content' => '<p>Use least privilege, test backups and review access regularly.</p>',
            'tags' => ['cloud security', 'IT services'],
            'reading_time_minutes' => 4,
        ]);
        $account = new SocialAutopostAccount([
            'tenant_id' => 1,
            'platform' => 'linkedin',
            'caption_template' => 'Cars for sale in Kenya: {title} {url}',
            'extra_hashtags' => '#KenyaCars #AutoImport',
        ]);
        $settings = SocialAutopostSetting::makeDefault(1);
        $service = app(SocialAutopostService::class);

        $caption = $service->formatCaption($post, $account, $settings, 'https://remitova.co.ke/blog/practical-cloud-security-small-teams');
        $hashtags = $service->buildHashtags($post, $account, $settings);

        $this->assertStringContainsString($post->title, $caption);
        $this->assertStringContainsString('https://remitova.co.ke/blog/practical-cloud-security-small-teams', $caption);
        $this->assertDoesNotMatchRegularExpression('/cars for sale|KenyaCars|AutoImport|automotive/i', $caption.' '.$hashtags);
        $this->assertStringContainsString('#ITServices', $hashtags);
    }

    public function test_legacy_marketplace_articles_are_not_eligible_for_social_publishing(): void
    {
        $admin = $this->makeAdmin();
        $legacyPost = BlogPost::query()->create([
            'tenant_id' => 1,
            'author_id' => $admin->id,
            'title' => 'Vehicle Marketplace Update #2026',
            'slug' => 'legacy-marketplace-update-2026',
            'category' => 'Buying Guides',
            'category_slug' => 'buying-guides',
            'excerpt' => 'A retired marketplace article.',
            'content' => '<p>Historical vehicle marketplace content retained for audit.</p>',
            'tags' => ['legacy'],
            'is_published' => true,
            'published_at' => now()->subMinute(),
        ]);

        $service = app(SocialAutopostService::class);
        $this->assertFalse($service->isPostEligible($legacyPost));
        $result = $service->queuePost($legacyPost, force: true, respectAutoFlag: false, scheduledAt: now());
        $this->assertSame(0, $result['queued']);
        $this->assertSame(0, SocialAutopostLog::query()->where('blog_post_id', $legacyPost->id)->count());
    }

    public function test_native_api_and_webhook_dispatchers_send_authentic_signed_payloads(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['id' => '999_111'], 200),
            'api.tumblr.com/v2/blog/*/posts' => Http::response(['meta' => ['status' => 201], 'response' => ['id_string' => '777888999']], 201),
            'api.x.com/2/tweets' => Http::response(['data' => ['id' => '189000123']], 201),
            'bsky.social/xrpc/com.atproto.server.createSession' => Http::response(['accessJwt' => 'bsky_jwt', 'did' => 'did:plc:abc123', 'handle' => 'remitova.bsky.social'], 200),
            'bsky.social/xrpc/com.atproto.repo.createRecord' => Http::response(['uri' => 'at://did:plc:abc123/app.bsky.feed.post/3kxyz'], 200),
            'mastodon.social/api/v1/statuses' => Http::response(['id' => '112233', 'url' => 'https://mastodon.social/@remitova/112233'], 200),
            'api.linkedin.com/v2/ugcPosts' => Http::response(['id' => 'urn:li:share:555'], 201),
            'dev.to/api/articles' => Http::response(['id' => 54321, 'url' => 'https://dev.to/remitova/post'], 201),
            'gql.hashnode.com' => Http::response(['data' => ['publishPost' => ['post' => ['id' => 'hn1', 'url' => 'https://blog.hashnode.dev/p']]]], 200),
            'news.example.com/wp-json/wp/v2/posts' => Http::response(['id' => 88, 'link' => 'https://news.example.com/p'], 201),
            'mag.example.com/ghost/api/admin/posts/*' => Http::response(['posts' => [['id' => 'gh1', 'url' => 'https://mag.example.com/p']]], 201),
            'discord.com/api/webhooks/*' => Http::response(['id' => 'disc99'], 200),
            'maker.ifttt.com/trigger/*' => Http::response('Congratulations!', 200),
            'hook.eu2.make.com/*' => Http::response(['id' => 'mk_123'], 200),
            'api.telegram.org/bot*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'remitova_bot']], 200),
        ]);

        $admin = $this->makeAdmin();
        $post = $this->makeUniquePost($admin, 1);
        $settings = SocialAutopostSetting::forTenant(1);
        $settings->update(['is_enabled' => true, 'posts_per_run' => 50, 'daily_global_limit' => 100]);

        $defs = [
            ['facebook', 'native_api', ['page_id' => '999'], ['access_token' => 'fb_tok']],
            ['tumblr', 'native_api', ['blog_identifier' => 'remitova.tumblr.com', 'client_id' => 'ck'], ['client_secret' => 'cs', 'access_token' => 'at', 'token_secret' => 'ts']],
            ['twitter', 'native_api', ['client_id' => 'xck'], ['client_secret' => 'xcs', 'access_token' => 'xat', 'token_secret' => 'xts']],
            ['bluesky', 'native_api', ['handle' => 'remitova.bsky.social'], ['app_password' => 'abcd-efgh-ijkl-mnop']],
            ['mastodon', 'native_api', ['instance_url' => 'https://mastodon.social'], ['access_token' => 'masto_tok']],
            ['linkedin', 'native_api', ['author_urn' => 'urn:li:organization:1234'], ['access_token' => 'li_tok']],
            ['devto', 'native_api', [], ['api_key' => 'dev_key_123']],
            ['hashnode', 'native_api', ['publication_id' => 'pub123'], ['access_token' => 'hn_tok']],
            ['wordpress', 'native_api', ['site_url' => 'https://news.example.com', 'username' => 'editor'], ['app_password' => 'wp_pass']],
            ['ghost', 'native_api', ['site_url' => 'https://mag.example.com'], ['admin_api_key' => '64a1bc23:0123456789abcdef0123456789abcdef']],
            ['discord', 'native_api', [], ['webhook_url' => 'https://discord.com/api/webhooks/1/abc']],
            ['ifttt', 'webhook_bridge', [], ['bridge_webhook_url' => 'https://maker.ifttt.com/trigger/blog/with/key/k123']],
            ['instagram', 'webhook_bridge', [], ['bridge_webhook_url' => 'https://hook.eu2.make.com/igbridge', 'bridge_signing_secret' => 'sig_secret_42', 'bridge_bearer_token' => 'br_99']],
        ];

        foreach ($defs as [$plat, $mode, $pub, $sec]) {
            $acc = SocialAutopostAccount::query()->create([
                'tenant_id' => 1,
                'platform' => $plat,
                'label' => "Acc {$plat}",
                'connection_mode' => $mode,
                'is_enabled' => true,
                'auto_post_new_blogs' => true,
                'max_posts_per_day' => 20,
                'max_posts_per_run' => 10,
                'min_interval_minutes' => 0,
                'public_config' => $pub,
            ]);
            $acc->mergeCredentials($sec);
            $acc->save();
        }

        $service = app(SocialAutopostService::class);
        $queued = $service->queuePost($post);
        $this->assertSame(count($defs), $queued['queued']);

        $exitCode = Artisan::call('kad:social-autopost-run', ['--limit' => 50]);
        $this->assertSame(0, $exitCode);
        $this->assertSame(count($defs), SocialAutopostLog::query()->where('status', 'sent')->count());

        // Verify Tumblr OAuth 1.0a HMAC-SHA1 header + NPF source_url
        Http::assertSent(static function (HttpClientRequest $req): bool {
            if (! str_contains($req->url(), 'api.tumblr.com/v2/blog/remitova.tumblr.com/posts')) {
                return false;
            }
            $auth = $req->header('Authorization')[0] ?? '';

            return str_starts_with($auth, 'OAuth ')
                && str_contains($auth, 'oauth_signature_method="HMAC-SHA1"')
                && ! empty($req['source_url']);
        });

        // Verify X (Twitter) tweet <= 280 chars + OAuth 1.0a header
        Http::assertSent(static function (HttpClientRequest $req): bool {
            if ($req->url() !== 'https://api.x.com/2/tweets') {
                return false;
            }
            $auth = $req->header('Authorization')[0] ?? '';

            return str_starts_with($auth, 'OAuth ') && mb_strlen((string) $req['text']) <= 280;
        });

        // Verify Ghost Admin API HS256 JWT header format (3 base64url segments)
        Http::assertSent(static function (HttpClientRequest $req): bool {
            if (! str_contains($req->url(), 'mag.example.com/ghost/api/admin/posts')) {
                return false;
            }
            $auth = $req->header('Authorization')[0] ?? '';

            return str_starts_with($auth, 'Ghost ') && count(explode('.', substr($auth, 6))) === 3;
        });

        // Verify Easy Webhook Bridge HMAC-SHA256 signature & Bearer header
        Http::assertSent(static function (HttpClientRequest $req): bool {
            if ($req->url() !== 'https://hook.eu2.make.com/igbridge') {
                return false;
            }
            $expected = 'sha256='.hash_hmac('sha256', $req->body(), 'sig_secret_42');

            return ($req->header('X-Remitova-Signature')[0] ?? '') === $expected
                && ($req->header('X-KAD-Signature')[0] ?? '') === $expected
                && ($req->header('X-Remitova-Event')[0] ?? '') === 'blog.published'
                && ($req->header('Authorization')[0] ?? '') === 'Bearer br_99'
                && ($req['platform'] ?? '') === 'instagram';
        });

        // Verify IFTTT value1/value2/value3 shape
        Http::assertSent(static function (HttpClientRequest $req): bool {
            return str_contains($req->url(), 'maker.ifttt.com/trigger/blog')
                && ! empty($req['value1']) && ! empty($req['value2']) && ! empty($req['value3']);
        });

        // Verify live Test Connection route updates status
        $tg = SocialAutopostAccount::query()->create([
            'tenant_id' => 1,
            'platform' => 'telegram',
            'label' => 'Test Bot',
            'connection_mode' => 'native_api',
            'is_enabled' => true,
            'public_config' => ['chat_id' => '@remitova'],
        ]);
        $tg->mergeCredentials(['bot_token' => '999:TESTBOT']);
        $tg->save();

        $this->actingAs($admin)
            ->post(route('admin.blog.social-autopost.accounts.test', $tg->id))
            ->assertSessionHas('success');
        $this->assertSame('ok', $tg->fresh()->last_test_status);
    }

    public function test_oauth_redirect_and_callback_validate_csrf_state_and_store_encrypted_page_token(): void
    {
        Http::fake([
            'graph.facebook.com/v21.0/oauth/access_token' => Http::response(['access_token' => 'user_tok_1', 'expires_in' => 5184000], 200),
            'graph.facebook.com/v21.0/me/accounts*' => Http::response(['data' => [['id' => '555666777', 'name' => 'Voitures Kenya', 'access_token' => 'page_tok_auto_999']]], 200),
        ]);

        $admin = $this->makeAdmin();
        $fb = SocialAutopostAccount::query()->create([
            'tenant_id' => 1,
            'platform' => 'facebook',
            'label' => 'FB OAuth Page',
            'connection_mode' => 'native_api',
            'is_enabled' => false,
            'public_config' => ['client_id' => 'meta_app_123'],
        ]);
        $fb->mergeCredentials(['client_secret' => 'meta_secret_456']);
        $fb->save();

        $redirect = $this->actingAs($admin)->get(route('admin.blog.social-autopost.oauth.redirect', $fb->id));
        $redirect->assertRedirect();
        $state = session('social_autopost_oauth.state');
        $this->assertNotEmpty($state);

        // Wrong state fails CSRF check
        $this->actingAs($admin)
            ->get(route('admin.blog.social-autopost.oauth.callback', ['platform' => 'facebook', 'state' => 'tampered', 'code' => 'abc']))
            ->assertSessionHas('error');

        // Valid OAuth flow exchanges code & auto-discovers Page ID + Page token
        $this->actingAs($admin)->get(route('admin.blog.social-autopost.oauth.redirect', $fb->id));
        $freshState = session('social_autopost_oauth.state');

        $this->actingAs($admin)
            ->get(route('admin.blog.social-autopost.oauth.callback', ['platform' => 'facebook', 'state' => $freshState, 'code' => 'valid_code']))
            ->assertRedirect(route('admin.blog.social-autopost.index'))
            ->assertSessionHas('success');

        $fb->refresh();
        $this->assertTrue($fb->is_enabled);
        $this->assertSame('555666777', $fb->publicValue('page_id'));
        $this->assertSame('page_tok_auto_999', $fb->credential('access_token'));
    }

    public function test_rich_rss_and_json_feeds_include_og_images_and_category_filtering(): void
    {
        $admin = $this->makeAdmin();
        $p1 = $this->makeUniquePost($admin, 1, 'Technology Guides');
        $p2 = $this->makeUniquePost($admin, 2, 'Digital Operations');

        $rss = $this->get('/blog/feed.xml');
        $rss->assertOk();
        $rss->assertSee('xmlns:media="http://search.yahoo.com/mrss/"', false);
        $rss->assertSee($p1->title);
        $rss->assertSee($p2->title);
        $rss->assertSee('<media:content', false);
        $rss->assertSee('<enclosure', false);

        $rssFiltered = $this->get('/blog/feed.xml?category=technology-guides');
        $rssFiltered->assertOk();
        $rssFiltered->assertSee($p1->title);
        $rssFiltered->assertDontSee($p2->title);

        $json = $this->get('/blog/feed.json?category=digital-operations');
        $json->assertOk();
        $json->assertJsonPath('version', 'https://jsonfeed.org/version/1.1');
        $json->assertJsonCount(1, 'items');
        $json->assertJsonPath('items.0.title', $p2->title);
    }
}
