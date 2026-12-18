<?php

namespace Tests\Feature;

use App\Services\Platform\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class CmsMediaAndPaginationTest extends TestCase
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
            'name' => 'CMS administrator', 'email' => 'cms-admin@example.test', 'role' => 'main_admin',
            'password' => Hash::make('correct-horse-battery'), 'verified_at' => now(),
            'two_factor_enabled' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return \App\Models\User::findOrFail($id)->createToken('cms-tests')->plainTextToken;
    }

    public function test_blog_index_redirects_to_the_unified_main_site_newsroom(): void
    {
        // The unified blog lives on the main RemitOva website: no module DB read,
        // no fallback page — every /isp/blog request is a permanent redirect.
        $response = $this->get('/blog')->assertStatus(301);
        self::assertStringEndsWith('/blog', (string) $response->headers->get('Location'));
    }

    public function test_published_cms_pages_are_discoverable_in_public_navigation(): void
    {
        DB::table('site_pages')->insert([
            [
                'slug' => 'mikrotik-router-setup', 'title' => 'MikroTik Router Setup', 'nav_label' => 'Router setup',
                'content' => '<p>Public guide.</p>', 'is_blog_post' => false, 'show_in_nav' => true, 'published' => true,
                'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'slug' => 'hidden-draft-guide', 'title' => 'Hidden draft', 'nav_label' => null, 'content' => 'Draft',
                'is_blog_post' => false, 'show_in_nav' => true, 'published' => false,
                'published_at' => null, 'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'slug' => 'editorial-blog-post', 'title' => 'Editorial article', 'nav_label' => null, 'content' => 'Blog post',
                'is_blog_post' => true, 'show_in_nav' => true, 'published' => true,
                'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ],
        ]);

        $html = (string)$this->get('/')->assertOk()->getContent();
        self::assertStringContainsString('<details class="public-pages-menu">', $html);
        self::assertStringContainsString('class="mobile-pages-list"', $html);
        self::assertStringContainsString('href="/mikrotik-router-setup">Router setup</a>', $html);
        self::assertStringNotContainsString('Hidden draft', $html);
        self::assertStringNotContainsString('Editorial article', $html);
    }

    public function test_admin_cms_list_filters_and_paginates_beyond_the_first_page(): void
    {
        $rows = [];
        for ($i = 1; $i <= 27; $i++) {
            $rows[] = [
                'slug' => 'router-cms-post-'.$i, 'title' => 'Router CMS post '.$i, 'content' => 'A router guide.',
                'category' => 'Routers', 'seo_keywords' => 'router, Kenya', 'is_blog_post' => true,
                'published' => true, 'published_at' => now()->subMinutes($i), 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        for ($i = 1; $i <= 35; $i++) {
            $rows[] = [
                'slug' => 'support-cms-page-'.$i, 'title' => 'Support CMS page '.$i, 'content' => 'A support page.',
                'category' => 'Support', 'seo_keywords' => null, 'is_blog_post' => false, 'published' => false,
                'published_at' => null, 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        DB::table('site_pages')->insert($rows);

        $token = $this->adminToken();
        $list = $this->withToken($token)->getJson('/api/admin/records/site-pages?page=2&per_page=10&kind=blog&status=published&category=Routers')
            ->assertOk()
            ->assertJsonPath('pagination.current_page', 2)
            ->assertJsonPath('pagination.has_more', true)
            ->assertJsonCount(10, 'rows')
            ->assertJsonPath('rows.0.category', 'Routers')
            ->assertJsonMissingPath('rows.0.content');

        $id = (int)$list->json('rows.0.id');
        $this->withToken($token)->getJson('/api/admin/records/site-pages/'.$id)
            ->assertOk()->assertJsonPath('row.content', 'A router guide.');
        $this->withToken($token)->getJson('/api/admin/records/site-pages?kind=all&status=draft')
            ->assertOk()->assertJsonCount(35, 'rows')->assertJsonPath('pagination.has_more', false);
        $this->withToken($token)->getJson('/api/admin/records/site-pages?kind=all&status=all')
            ->assertOk()->assertJsonCount(50, 'rows')->assertJsonPath('pagination.has_more', true);
    }

    public function test_admin_can_upload_same_origin_cms_images_and_cannot_delete_referenced_media(): void
    {
        Storage::fake('public');
        $token = $this->adminToken();
        $upload = $this->withToken($token)->withHeaders(['Accept' => 'application/json'])->post('/api/admin/records/site-pages/images', [
            'image' => UploadedFile::fake()->image('cover.png', 32, 24),
        ])->assertCreated();
        $url = (string)$upload->json('url');
        self::assertMatchesRegularExpression('~^/storage/content-media/[a-z0-9-]+\.png$~', $url);
        Storage::disk('public')->assertExists((string)$upload->json('path'));

        $this->withToken($token)->postJson('/api/admin/records/site-pages', [
            'slug' => 'uploaded-cover-page', 'title' => 'Uploaded cover page', 'content' => '<p>Created from the CMS.</p>',
            'image_url' => $url, 'seo_keywords' => 'Kenya, router support', 'published' => true,
        ])->assertCreated()->assertJsonPath('row.image_url', $url);

        $this->get('/og/cms/uploaded-cover-page.svg')->assertOk()->assertSee('RemitOva.co.ke')->assertSee($url);
        $this->withToken($token)->deleteJson('/api/admin/records/site-pages/images', ['url' => $url])
            ->assertStatus(409)
            ->assertJsonPath('message', 'This image is still used by a page or blog post.');
        Storage::disk('public')->assertExists((string)$upload->json('path'));
    }
}
