<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209. */

namespace Tests\Feature;

use App\Models\BlogPost;
use App\Models\User;
use App\Support\BlogGenerationGuard;
use App\Support\BlogTooSimilarException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Proves the blog generation function enforces the 0.99 similarity check:
 * anything at/above 0.99 similarity to an existing post is rejected or
 * regenerated before it can be written.
 */
class BlogGenerationSimilarityGuardTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): User
    {
        return User::query()->firstOrCreate(
            ['email' => 'guard.admin@example.test'],
            [
                'tenant_id' => 1,
                'name' => 'Guard Admin',
                'phone' => '+254711000991',
                'role' => 'admin',
                'is_verified' => true,
                'password' => Hash::make('AdminSecret!2026'),
            ],
        );
    }

    private function seedPublishedPost(string $title, string $content): BlogPost
    {
        return BlogPost::query()->create([
            'author_id' => $this->makeAdmin()->id,
            'title' => $title,
            'slug' => \Illuminate\Support\Str::slug($title).'-'.uniqid(),
            'category' => 'Hosting',
            'content' => $content,
            'excerpt' => 'Existing published article used as the similarity baseline.',
            'is_published' => true,
            'published_at' => now()->subDay(),
        ]);
    }

    private function freshArticleBody(string $topic): string
    {
        return '<p>Exploring '.$topic.' with a completely distinct opening paragraph that discusses '
            .'unique operational considerations, measurement approaches, rollout sequencing and '
            .'ownership models for teams adopting '.$topic.' inside modern digital programmes.</p>'
            .'<h2>Why it matters</h2><p>Stakeholders usually underestimate the planning effort behind '
            .$topic.' until delivery begins. A deliberate approach reduces surprises.</p>'
            .'<h2>Practical steps</h2><ul><li>Define success metrics first</li><li>Assign a single accountable owner</li>'
            .'<li>Review progress on a fixed cadence</li></ul>';
    }

    public function test_identical_content_is_rejected_at_or_above_99_percent(): void
    {
        $body = $this->freshArticleBody('managed cloud hosting');
        $this->seedPublishedPost('Managed Cloud Hosting Buyer Guide', $body);

        $this->assertSame(1.0, BlogGenerationGuard::similarity($body, $body), 'Identical text must score 1.0');

        $this->expectException(BlogTooSimilarException::class);
        BlogGenerationGuard::assertFresh('Managed Cloud Hosting Buyer Guide', $body);
    }

    public function test_near_identical_content_above_threshold_is_rejected(): void
    {
        $original = $this->freshArticleBody('domain reseller programmes');
        $this->seedPublishedPost('Domain Reseller Programmes Explained', $original);

        // Near-identical with a single character changed: similarity stays >= 0.99.
        $nearDuplicate = str_replace('deliberate approach', 'deliberate approoch', $original);

        $similarity = BlogGenerationGuard::similarity($original, $nearDuplicate);
        $this->assertGreaterThanOrEqual(0.99, $similarity, 'Near-duplicate must be at/above the 0.99 threshold');

        $this->expectException(BlogTooSimilarException::class);
        BlogGenerationGuard::assertFresh('Domain Reseller Programmes Explained', $nearDuplicate);
    }

    public function test_distinct_content_is_accepted(): void
    {
        $this->seedPublishedPost(
            'Email Authentication for Small Teams',
            '<p>Sender frameworks, SPF flattening strategies and mailbox migration checklists for '
            .'lean IT teams rolling out new domains across several countries.</p>',
        );

        $candidate = $this->freshArticleBody('disaster recovery testing');
        BlogGenerationGuard::assertFresh('Disaster Recovery Testing Calendar', $candidate);

        $this->assertFalse(BlogGenerationGuard::isTooSimilar('Disaster Recovery Testing Calendar', $candidate));
        $match = BlogGenerationGuard::mostSimilar('Disaster Recovery Testing Calendar', $candidate);
        $this->assertLessThan(0.99, $match['similarity']);
    }

    public function test_generate_unique_regenerates_until_fresh(): void
    {
        $existing = $this->seedPublishedPost(
            'Website Performance Budgets',
            '<p>Performance budgets cover image weight, script execution and font loading for teams '
            .'shipping marketing sites with strict conversion targets.</p>',
        );

        $duplicated = '<p>Performance budgets cover image weight, script execution and font loading for teams '
            .'shipping marketing sites with strict conversion targets.</p>';

        $result = BlogGenerationGuard::generateUnique(
            fn (int $attempt): array => [
                'title' => $attempt === 1 ? $existing->title : 'Runtime Observability Playbooks',
                'content' => $attempt === 1 ? $duplicated : $this->freshArticleBody('runtime observability'),
            ],
            null,
            1,
            5,
        );

        $this->assertSame(2, $result['attempts'], 'First attempt was a duplicate and must be regenerated');
        $this->assertSame('Runtime Observability Playbooks', $result['title']);
        $this->assertLessThan(0.99, BlogGenerationGuard::similarity($duplicated, $result['content']));
    }

    public function test_generate_unique_rejects_after_max_attempts(): void
    {
        $body = $this->freshArticleBody('payment gateway reconciliation');
        $this->seedPublishedPost('Payment Gateway Reconciliation Walkthrough', $body);

        $this->expectException(BlogTooSimilarException::class);

        BlogGenerationGuard::generateUnique(
            fn (int $attempt): array => [
                'title' => 'Payment Gateway Reconciliation Walkthrough',
                'content' => $body,
            ],
            null,
            1,
            3,
        );
    }

    public function test_admin_blog_save_rejects_99_percent_duplicate_content(): void
    {
        $admin = $this->makeAdmin();
        $body = $this->freshArticleBody('server monitoring baselines');
        $existing = $this->seedPublishedPost('Server Monitoring Baselines for Lean Teams', $body);
        $before = BlogPost::query()->count();

        $this->actingAs($admin)
            ->post(route('admin.blog.save'), [
                'title' => 'Server Monitoring Baselines for Lean Teams',
                'slug' => 'server-monitoring-baselines-clone',
                'category' => 'Hosting',
                'tags' => 'monitoring',
                'content' => $body,
                'is_published' => 1,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame($before, BlogPost::query()->count(), 'Duplicate submission must not create a post');

        $error = session('error');
        $this->assertIsString($error);
        $this->assertStringContainsString('rejected', strtolower($error));
        $this->assertSame(
            $existing->id,
            BlogPost::query()->latest('id')->value('id'),
            'The existing post must remain the newest row — nothing may be written',
        );
    }

    public function test_admin_blog_save_allows_fresh_content(): void
    {
        $admin = $this->makeAdmin();
        $this->seedPublishedPost(
            'TLS Certificate Renewal Routines',
            '<p>Automated renewal, inventory ownership and expiry alerting for organizations managing '
            .'hundreds of certificates across environments.</p>',
        );
        $before = BlogPost::query()->count();

        $this->actingAs($admin)
            ->post(route('admin.blog.save'), [
                'title' => 'Cost Modelling for Multi Region Deployments',
                'slug' => 'cost-modelling-multi-region',
                'category' => 'Cloud & Infrastructure',
                'content' => $this->freshArticleBody('multi region cost modelling'),
                'is_published' => 1,
            ])
            ->assertRedirect(route('admin.blog.index'))
            ->assertSessionHas('success');

        $this->assertSame($before + 1, BlogPost::query()->count());
    }
}
