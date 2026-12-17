<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RemitovaKnowledgeBaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_search_shows_only_published_visible_articles_and_escapes_body_text(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $otherTenant = Tenant::query()->create([
            'name' => 'Knowledge Other Tenant', 'slug' => 'knowledge-other-tenant', 'country_code' => 'KE',
            'country_name' => 'Kenya', 'primary_domain' => 'knowledge-other.example.test', 'status' => 'active',
        ]);
        $insert = function (string $title, string $slug, int $ownerTenant, string $status, ?string $publishedAt, string $body): void {
            DB::table('remitova_knowledge_articles')->insert([
                'tenant_id' => $ownerTenant, 'category' => 'Billing', 'title' => $title, 'slug' => $slug,
                'summary' => 'Invoice and account guide', 'body' => $body, 'status' => $status,
                'published_at' => $publishedAt, 'created_at' => now(), 'updated_at' => now(),
            ]);
        };
        $insert('Invoice payment guide', 'invoice-guide', $tenantId, 'published', now()->subDay(), 'Use <script>alert("unsafe")</script> carefully.');
        $insert('Unpublished billing draft', 'billing-draft', $tenantId, 'draft', null, 'Hidden draft content is not public.');
        $insert('Future release article', 'future-article', $tenantId, 'published', now()->addDay(), 'Future content is not public.');
        $insert('Other tenant secret guide', 'other-tenant-guide', (int) $otherTenant->id, 'published', now()->subDay(), 'Private other tenant content.');

        $this->get('/knowledgebase?q=invoice')->assertOk()
            ->assertSee('Invoice payment guide')->assertDontSee('Unpublished billing draft')
            ->assertDontSee('Future release article')->assertDontSee('Other tenant secret guide');
        $this->get('/knowledgebase/invoice-guide')->assertOk()
            ->assertSee('Invoice payment guide')->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert', false);
        $this->get('/knowledgebase/other-tenant-guide')->assertNotFound();
        $this->get('/portal/knowledgebase')->assertRedirect('/knowledgebase');
    }

    public function test_tenant_admin_can_create_publish_unpublish_and_delete_articles_with_audit(): void
    {
        $tenantId = (int) DB::table('tenants')->where('is_primary', true)->value('id');
        $admin = User::query()->create(['tenant_id' => $tenantId, 'name' => 'Knowledge Admin', 'email' => 'knowledge-admin@example.test', 'password' => bcrypt('secret'), 'role' => 'admin']);
        $customer = User::query()->create(['tenant_id' => $tenantId, 'name' => 'Knowledge Customer', 'email' => 'knowledge-client@example.test', 'password' => bcrypt('secret'), 'role' => 'user']);

        $this->actingAs($customer)->get(route('admin.remitova.knowledge.index'))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.remitova.knowledge.store'), [
            'title' => 'Using a service invoice', 'category' => 'Billing', 'summary' => 'A clear billing guide.',
            'body' => 'Review the invoice, confirm the currency, and use an enabled payment method.', 'status' => 'published',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $article = DB::table('remitova_knowledge_articles')->where('tenant_id', $tenantId)->where('slug', 'using-a-service-invoice')->first();
        $this->assertNotNull($article);
        $otherTenant = Tenant::query()->create([
            'name' => 'Admin Boundary Tenant', 'slug' => 'admin-boundary-tenant', 'country_code' => 'KE',
            'country_name' => 'Kenya', 'primary_domain' => 'admin-boundary.example.test', 'status' => 'active',
        ]);
        $otherArticleId = DB::table('remitova_knowledge_articles')->insertGetId([
            'tenant_id' => $otherTenant->id, 'title' => 'Not yours', 'slug' => 'not-yours',
            'category' => 'General', 'body' => 'This belongs to another tenant.', 'status' => 'draft',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($admin)->patch(route('admin.remitova.knowledge.update', $otherArticleId), [
            'title' => 'Cross tenant edit', 'category' => 'General', 'body' => 'Should not change the other tenant content.', 'status' => 'published',
        ])->assertNotFound();
        $this->actingAs($admin)->delete(route('admin.remitova.knowledge.delete', $otherArticleId))->assertNotFound();
        $this->assertDatabaseHas('remitova_knowledge_articles', ['id' => $otherArticleId, 'title' => 'Not yours']);
        $this->assertNotNull($article->published_at);
        $this->assertDatabaseHas('remitova_audit_logs', ['action' => 'knowledge.article_created', 'subject_id' => $article->id, 'tenant_id' => $tenantId]);

        $this->actingAs($admin)->patch(route('admin.remitova.knowledge.update', $article->id), [
            'title' => $article->title, 'slug' => $article->slug, 'category' => $article->category,
            'summary' => $article->summary, 'body' => $article->body, 'status' => 'draft',
        ])->assertRedirect();
        $this->get('/knowledgebase/using-a-service-invoice')->assertNotFound();
        $this->actingAs($admin)->delete(route('admin.remitova.knowledge.delete', $article->id))->assertRedirect();
        $this->assertDatabaseMissing('remitova_knowledge_articles', ['id' => $article->id]);
        $this->assertDatabaseHas('remitova_audit_logs', ['action' => 'knowledge.article_deleted', 'subject_id' => $article->id]);
    }
}
