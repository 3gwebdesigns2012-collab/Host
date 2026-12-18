<?php

namespace Tests\Feature;

use App\Services\Platform\PlatformSettings;
use App\Support\BlogContentSimilarity;
use App\Support\PublicPageCatalog;
use Database\Seeders\PublicContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class PublicBlogDraftBatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PlatformSettings::flush();
    }

    private function adminToken(): string
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Editorial administrator', 'email' => 'editor@example.test', 'role' => 'main_admin',
            'password' => Hash::make('correct-horse-battery'), 'verified_at' => now(),
            'two_factor_enabled' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return \App\Models\User::findOrFail($id)->createToken('blog-editorial-tests')->plainTextToken;
    }

    public function test_generation_is_unique_resumable_bounded_and_published_immediately(): void
    {
        $seeder = app(PublicContentSeeder::class);
        $first = $seeder->seedBlogBatch(3, 2);

        self::assertSame(2, $first['created']);
        self::assertSame(2, $first['published']);
        self::assertSame(2, $first['after']);
        self::assertSame(1, $first['sequence_from']);
        self::assertGreaterThanOrEqual(1, $first['sequence_to']);
        self::assertSame(PublicPageCatalog::BLOG_SIMILARITY_THRESHOLD, $first['similarity_threshold']);

        $rows = DB::table('site_pages')->where('is_blog_post', true)->orderBy('generation_sequence')->get();
        self::assertCount(2, $rows);
        self::assertNotSame($rows[0]->title, $rows[1]->title);
        self::assertNotSame($rows[0]->content, $rows[1]->content);
        $similarity = new BlogContentSimilarity();
        foreach ($rows as $row) {
            $signature = BlogContentSimilarity::fingerprint([
                'title' => $row->title, 'summary' => $row->summary, 'content' => $row->content,
            ]);
            self::assertFalse($similarity->hasNearDuplicate($signature), 'A generated batch must not contain posts at or above the 0.90 threshold.');
            $similarity->add($signature);
        }
        foreach ($rows as $row) {
            self::assertTrue((bool) $row->published);
            self::assertFalse((bool) $row->editorial_reviewed);
            self::assertNotNull($row->published_at);
            self::assertSame('/og/cms/'.$row->slug.'.svg', $row->image_url);
            self::assertSame($row->image_url, $row->seo_image_url);
            self::assertStringContainsString($row->category, html_entity_decode($row->content, ENT_QUOTES | ENT_HTML5));
            self::assertStringContainsString('RemitOva.co.ke shares practical network guidance.', $row->content);
            self::assertStringContainsString('Verify commands and device-specific behaviour', $row->content);
            self::assertStringNotContainsString('draft is prepared for technical review', $row->content);
            self::assertStringContainsString('Kenya', $row->seo_keywords);
            $this->get('/blog/'.$row->slug)->assertOk();
            $artwork = $this->get('/og/cms/'.$row->slug.'.svg')->assertOk()->getContent();
            self::assertStringContainsString('RemitOva.co.ke', $artwork);
            self::assertStringContainsString('data-topic-art=', $artwork);
        }

        $second = $seeder->seedBlogBatch(3, 2);
        self::assertSame(1, $second['created']);
        self::assertSame(1, $second['published']);
        self::assertSame(3, $second['after']);
        self::assertSame($first['sequence_to'] + 1, $second['sequence_from']);
        self::assertGreaterThanOrEqual($second['sequence_from'], $second['sequence_to']);

        $finished = $seeder->seedBlogBatch(3, 2);
        self::assertSame(0, $finished['created']);
        self::assertSame(0, $finished['published']);
        self::assertSame(3, DB::table('site_pages')->where('is_blog_post', true)->count());
    }

    public function test_artisan_command_runs_one_explicit_batch(): void
    {
        self::assertSame(0, Artisan::call('cms:seed-public-blog', ['--target' => 4, '--batch-size' => 2]));
        self::assertSame(2, DB::table('site_pages')->where('is_blog_post', true)->count());
        self::assertSame(2, DB::table('site_pages')->where('is_blog_post', true)->where('published', true)->count());
        self::assertSame(0, DB::table('site_pages')->where('is_blog_post', true)->where('published', false)->count());
    }

    public function test_admin_generation_endpoint_creates_and_publishes_two_thousand_unique_posts(): void
    {
        $response = $this->withToken($this->adminToken())->postJson('/api/admin/records/site-pages/generate', [])
            ->assertCreated()
            ->assertJsonPath('result.created', PublicPageCatalog::BLOG_ADMIN_GENERATION_BATCH_SIZE)
            ->assertJsonPath('result.published', PublicPageCatalog::BLOG_ADMIN_GENERATION_BATCH_SIZE)
            ->assertJsonPath('result.similarity_threshold', PublicPageCatalog::BLOG_SIMILARITY_THRESHOLD);

        self::assertSame(PublicPageCatalog::BLOG_ADMIN_GENERATION_BATCH_SIZE, (int)$response->json('result.after'));
        $rows = DB::table('site_pages')->where('is_blog_post', true)->orderBy('generation_sequence')->get(['slug', 'image_url', 'seo_image_url', 'published', 'editorial_reviewed', 'published_at']);
        self::assertCount(PublicPageCatalog::BLOG_ADMIN_GENERATION_BATCH_SIZE, $rows);
        self::assertSame(PublicPageCatalog::BLOG_ADMIN_GENERATION_BATCH_SIZE, $rows->pluck('image_url')->unique()->count());
        foreach ($rows as $row) {
            self::assertTrue((bool)$row->published);
            self::assertFalse((bool)$row->editorial_reviewed);
            self::assertNotNull($row->published_at);
            self::assertSame('/og/cms/'.$row->slug.'.svg', $row->image_url);
            self::assertSame($row->image_url, $row->seo_image_url);
        }
        $this->get('/blog/'.$rows->first()->slug)->assertOk();
        $firstArtwork = (string)$this->get($rows->first()->seo_image_url)->assertOk()->getContent();
        self::assertStringContainsString('RemitOva.co.ke', $firstArtwork);
        self::assertStringContainsString('data-topic-art="router"', $firstArtwork);
    }

    public function test_admin_can_publish_all_generated_drafts_without_publishing_manual_drafts(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $token = $this->adminToken();
        $now = now()->subMinutes(10);
        $generated = [];
        foreach (['bulk-router-one' => 88001, 'bulk-router-two' => 88002] as $slug => $sequence) {
            $generated[] = [
                'slug' => $slug, 'title' => 'Bulk publication topic '.$sequence,
                'summary' => 'A generated network troubleshooting guide.',
                'content' => '<p>Safe, topic-specific network guidance.</p>',
                'image_url' => '/og/cms/'.$slug.'.svg', 'seo_image_url' => '/og/cms/'.$slug.'.svg',
                'seo_title' => 'Bulk publication topic | RemitOva.co.ke',
                'seo_description' => 'Network troubleshooting guidance for operators.',
                'seo_keywords' => 'network troubleshooting, Kenya', 'category' => 'Routers & MikroTik',
                'is_blog_post' => true, 'show_in_nav' => false, 'published' => false,
                'editorial_reviewed' => false, 'editorial_reviewed_by' => null, 'editorial_reviewed_at' => null,
                'published_at' => null, 'generation_sequence' => $sequence,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('site_pages')->insert($generated);
        DB::table('site_pages')->insert([
            'slug' => 'manual-unpublished-article', 'title' => 'Manual unpublished article',
            'content' => '<p>Leave this ordinary CMS draft alone.</p>',
            'is_blog_post' => true, 'published' => false, 'generation_sequence' => null,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        $this->withToken($token)->postJson('/api/admin/records/site-pages/publish-all', [])
            ->assertOk()
            ->assertJsonPath('result.published', 2)
            ->assertJsonPath('result.remaining', 0);

        foreach (['bulk-router-one', 'bulk-router-two'] as $slug) {
            $row = DB::table('site_pages')->where('slug', $slug)->first();
            self::assertTrue((bool)$row->published);
            self::assertFalse((bool)$row->editorial_reviewed, 'Publishing in bulk must not misrepresent a human review.');
            self::assertNull($row->editorial_reviewed_at);
            self::assertNull($row->editorial_reviewed_by);
            self::assertNotNull($row->published_at);
        }
        self::assertFalse((bool)DB::table('site_pages')->where('slug', 'manual-unpublished-article')->value('published'));
        $this->get('/blog/bulk-router-one')->assertOk();
        $artwork = (string)$this->get('/og/cms/bulk-router-one.svg')->assertOk()->getContent();
        self::assertStringContainsString('RemitOva.co.ke', $artwork);
        self::assertStringContainsString('data-topic-art="router"', $artwork);
    }

    public function test_bulk_publish_reports_when_no_generated_drafts_remain(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->withToken($this->adminToken())->postJson('/api/admin/records/site-pages/publish-all', [])
            ->assertOk()
            ->assertJsonPath('result.published', 0)
            ->assertJsonPath('result.remaining', 0);
    }

    public function test_legacy_generated_draft_disclaimer_is_rewritten_without_database_changes(): void
    {
        app(PublicContentSeeder::class)->seedBlogBatch(1, 1);
        $post = DB::table('site_pages')->where('is_blog_post', true)->first();
        self::assertNotNull($post);
        $legacyBody = str_replace(
            'RemitOva.co.ke shares practical network guidance.',
            'This RemitOva.co.ke draft is prepared for technical review.',
            (string) $post->content,
        );
        $legacyBody = str_replace('before applying changes.', 'before publishing.', $legacyBody);
        DB::table('site_pages')->where('id', $post->id)->update(['content' => $legacyBody]);

        $html = (string) $this->get('/blog/'.$post->slug)->assertOk()->getContent();
        self::assertStringContainsString('RemitOva.co.ke shares practical network guidance.', $html);
        self::assertStringNotContainsString('This RemitOva.co.ke draft is prepared for technical review.', $html);
        self::assertStringContainsString('before applying changes.', $html);
        self::assertStringNotContainsString('before publishing.', $html);
        self::assertSame($legacyBody, (string) DB::table('site_pages')->where('id', $post->id)->value('content'));
    }

    public function test_blog_article_reuses_its_branded_og_card_mid_article_with_alt_text(): void
    {
        DB::table('site_pages')->insert([
            'slug' => 'brand-og-test', 'title' => 'M-Pesa Payment Reconciliation for ISPs',
            'summary' => 'A visible summary on the white article card.',
            'content' => '<p>Beginning of the guide.</p><p>Middle context for the operator.</p><p>Ending checklist for the reader.</p>',
            'image_url' => '/og/cms/brand-og-test.svg', 'seo_image_url' => '/og/cms/brand-og-test.svg',
            'category' => 'ISP Operations',
            'is_blog_post' => true, 'published' => true, 'published_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $html = (string)$this->get('/blog/brand-og-test')->assertOk()->getContent();
        self::assertStringContainsString('<figure class="article-og-card">', $html);
        self::assertStringContainsString('<p class="article-summary">A visible summary on the white article card.</p>', $html);
        self::assertStringContainsString('.blog-article .article-summary{color:#31415d', $html);
        self::assertStringContainsString('alt="RemitOva.co.ke Open Graph image for M-Pesa Payment Reconciliation for ISPs"', $html);
        self::assertStringContainsString('/og/cms/brand-og-test.svg', $html);
        $bodyStart = strpos($html, '<div class="body">');
        self::assertNotFalse($bodyStart);
        $middle = strpos($html, 'Middle context for the operator.', $bodyStart);
        $card = strpos($html, '<figure class="article-og-card">', $bodyStart);
        $ending = strpos($html, 'Ending checklist for the reader.', $bodyStart);
        self::assertNotFalse($middle);
        self::assertNotFalse($card);
        self::assertNotFalse($ending);
        self::assertLessThan($card, $middle);
        self::assertLessThan($ending, $card);

        $this->get('/og/cms/brand-og-test.svg')->assertOk()
            ->assertSee('RemitOva.co.ke')
            ->assertSee('data-topic-art="payments"', false);

        DB::table('site_pages')->insert([
            'slug' => 'fibre-og-test', 'title' => 'Fibre Link Troubleshooting Basics',
            'content' => '<p>Fibre link checks.</p>', 'category' => 'Troubleshooting',
            'is_blog_post' => true, 'published' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->get('/og/cms/fibre-og-test.svg')->assertOk()
            ->assertSee('data-topic-art="fiber"', false);
    }

    public function test_generated_posts_publish_immediately_and_editorial_edits_require_review(): void
    {
        app(PublicContentSeeder::class)->seedBlogBatch(1, 1);
        $post = DB::table('site_pages')->where('is_blog_post', true)->first();
        self::assertNotNull($post);
        self::assertTrue((bool)$post->published);
        self::assertFalse((bool)$post->editorial_reviewed);
        self::assertNotNull($post->published_at);
        $token = $this->adminToken();
        $toggleUrl = '/api/admin/records/site-pages/'.$post->id.'/toggle';

        // Saving an auto-published article without changing it must not be rejected just because
        // its editorial-review flag truthfully remains false.
        $this->withToken($token)->putJson('/api/admin/records/site-pages/'.$post->id, [
            'editorial_reviewed' => false,
            'published' => true,
        ])->assertOk()->assertJsonPath('row.published', true)->assertJsonPath('row.editorial_reviewed', false);

        $this->withToken($token)->patchJson($toggleUrl, ['field' => 'published'])
            ->assertOk()->assertJsonPath('published', false);
        $this->withToken($token)->patchJson($toggleUrl, ['field' => 'published'])->assertUnprocessable();
        $this->withToken($token)->putJson('/api/admin/records/site-pages/'.$post->id, [
            'editorial_reviewed' => true,
        ])->assertOk()->assertJsonPath('row.editorial_reviewed', true);
        self::assertNotNull(DB::table('site_pages')->where('id', $post->id)->value('editorial_reviewed_at'));
        self::assertSame((int) DB::table('users')->where('email', 'editor@example.test')->value('id'), (int) DB::table('site_pages')->where('id', $post->id)->value('editorial_reviewed_by'));

        $this->withToken($token)->patchJson($toggleUrl, ['field' => 'published'])
            ->assertOk()->assertJsonPath('published', true);
        $this->get('/blog/'.$post->slug)->assertOk();
        $this->get('/sitemap/pages/1.xml')->assertOk()->assertSee('/blog/'.$post->slug);

        // The real generic CMS edit form submits all current values, including stale true review
        // and publication switches. An editorial edit must still reset both instead of republishing.
        $this->withToken($token)->putJson('/api/admin/records/site-pages/'.$post->id, [
            'content' => '<p>Updated technical guidance that needs another review.</p>',
            'editorial_reviewed' => true,
            'published' => true,
        ])->assertOk()->assertJsonPath('row.editorial_reviewed', false)->assertJsonPath('row.published', false);
        self::assertNull(DB::table('site_pages')->where('id', $post->id)->value('editorial_reviewed_at'));
        $this->get('/blog/'.$post->slug)->assertNotFound();
        $this->get('/sitemap/pages/1.xml')->assertNotFound();

        $this->withToken($token)->putJson('/api/admin/records/site-pages/'.$post->id, [
            'editorial_reviewed' => true,
        ])->assertOk()->assertJsonPath('row.editorial_reviewed', true);
        $this->withToken($token)->patchJson($toggleUrl, ['field' => 'published'])
            ->assertOk()->assertJsonPath('published', true);
        $this->withToken($token)->putJson('/api/admin/records/site-pages/'.$post->id, [
            'editorial_reviewed' => false,
            'published' => true,
        ])->assertOk()->assertJsonPath('row.editorial_reviewed', false)->assertJsonPath('row.published', false);
        $this->get('/blog/'.$post->slug)->assertNotFound();
    }
}
