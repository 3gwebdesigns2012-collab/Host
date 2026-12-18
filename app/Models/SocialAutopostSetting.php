<?php

/* This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. */

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Scopes\TenantScope;
use App\Support\SocialPlatformCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SocialAutopostSetting extends Model
{
    use BelongsToTenant;

    protected $table = 'social_autopost_settings';

    protected $fillable = [
        'tenant_id',
        'is_enabled',
        'auto_queue_on_publish',
        'dispatch_immediately_on_single_publish',
        'auto_queue_on_bulk_generate',
        'bulk_queue_limit',
        'posts_per_run',
        'daily_global_limit',
        'min_interval_minutes',
        'include_categories',
        'default_caption_template',
        'default_hashtags',
        'utm_enabled',
        'never_repost_duplicates',
        'rss_feed_limit',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'is_enabled' => 'boolean',
        'auto_queue_on_publish' => 'boolean',
        'dispatch_immediately_on_single_publish' => 'boolean',
        'auto_queue_on_bulk_generate' => 'boolean',
        'bulk_queue_limit' => 'integer',
        'posts_per_run' => 'integer',
        'daily_global_limit' => 'integer',
        'min_interval_minutes' => 'integer',
        'include_categories' => 'array',
        'utm_enabled' => 'boolean',
        'never_repost_duplicates' => 'boolean',
        'rss_feed_limit' => 'integer',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function defaultAttributes(int $tenantId = 1): array
    {
        return [
            'tenant_id' => $tenantId,
            'is_enabled' => false,
            'auto_queue_on_publish' => true,
            'dispatch_immediately_on_single_publish' => false,
            'auto_queue_on_bulk_generate' => false,
            'bulk_queue_limit' => 10,
            'posts_per_run' => 5,
            'daily_global_limit' => 30,
            'min_interval_minutes' => 30,
            'include_categories' => null,
            'default_caption_template' => SocialPlatformCatalog::DEFAULT_CAPTION_TEMPLATE,
            'default_hashtags' => '#ITServices #Software #Cloud #Cybersecurity #Remitova',
            'utm_enabled' => true,
            'never_repost_duplicates' => true,
            'rss_feed_limit' => 30,
        ];
    }

    public static function makeDefault(?int $tenantId = null): self
    {
        $tid = $tenantId ?? (function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1);

        return new self(self::defaultAttributes($tid));
    }

    public static function tableReady(): bool
    {
        try {
            return Schema::hasTable('social_autopost_settings')
                && Schema::hasTable('social_autopost_accounts')
                && Schema::hasTable('social_autopost_logs');
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Idempotently create the 3 Blog Social Autopost tables using indexed unsignedBigInteger
     * foreign references (avoids MariaDB/MySQL errno 150 foreign-key engine mismatches on shared hosts).
     */
    public static function createSchemaTables(): void
    {
        if (! Schema::hasTable('social_autopost_settings')) {
            Schema::create('social_autopost_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->unique();
                $table->boolean('is_enabled')->default(false);
                $table->boolean('auto_queue_on_publish')->default(true);
                $table->boolean('dispatch_immediately_on_single_publish')->default(false);
                $table->boolean('auto_queue_on_bulk_generate')->default(false);
                $table->unsignedSmallInteger('bulk_queue_limit')->default(10);
                $table->unsignedSmallInteger('posts_per_run')->default(5);
                $table->unsignedSmallInteger('daily_global_limit')->default(30);
                $table->unsignedSmallInteger('min_interval_minutes')->default(30);
                $table->json('include_categories')->nullable();
                $table->text('default_caption_template')->nullable();
                $table->string('default_hashtags', 400)->nullable();
                $table->boolean('utm_enabled')->default(true);
                $table->boolean('never_repost_duplicates')->default(true);
                $table->unsignedSmallInteger('rss_feed_limit')->default(30);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('social_autopost_accounts')) {
            Schema::create('social_autopost_accounts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->string('platform', 40)->index();
                $table->string('label', 120);
                $table->string('connection_mode', 24)->default('native_api');
                $table->boolean('is_enabled')->default(false)->index();
                $table->boolean('auto_post_new_blogs')->default(true);
                $table->unsignedSmallInteger('max_posts_per_day')->default(5);
                $table->unsignedSmallInteger('max_posts_per_run')->default(2);
                $table->unsignedSmallInteger('min_interval_minutes')->default(30);
                $table->boolean('include_image')->default(true);
                $table->text('caption_template')->nullable();
                $table->string('extra_hashtags', 300)->nullable();
                $table->json('categories_filter')->nullable();
                $table->json('public_config')->nullable();
                $table->longText('credentials_encrypted')->nullable();
                $table->timestamp('oauth_expires_at')->nullable();
                $table->timestamp('last_tested_at')->nullable();
                $table->string('last_test_status', 20)->nullable();
                $table->string('last_test_message', 500)->nullable();
                $table->timestamp('last_posted_at')->nullable();
                $table->unsignedSmallInteger('posts_sent_today')->default(0);
                $table->date('posts_sent_today_date')->nullable();
                $table->unsignedInteger('total_posts_sent')->default(0);
                $table->unsignedSmallInteger('consecutive_failures')->default(0);
                $table->text('last_error')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'platform'], 'sap_acc_tenant_platform_idx');
                $table->index(['tenant_id', 'is_enabled'], 'sap_acc_tenant_enabled_idx');
            });
        }

        if (! Schema::hasTable('social_autopost_logs')) {
            Schema::create('social_autopost_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->default(1)->index();
                $table->unsignedBigInteger('account_id')->index();
                $table->unsignedBigInteger('blog_post_id')->index();
                $table->string('platform', 40)->index();
                $table->string('connection_mode', 24)->default('native_api');
                $table->string('status', 20)->default('queued')->index();
                $table->text('caption_preview')->nullable();
                $table->string('target_url', 500)->nullable();
                $table->string('image_url', 500)->nullable();
                $table->string('external_post_id', 191)->nullable();
                $table->string('external_post_url', 500)->nullable();
                $table->unsignedSmallInteger('http_status')->nullable();
                $table->text('response_excerpt')->nullable();
                $table->text('error_message')->nullable();
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->timestamp('scheduled_at')->nullable()->index();
                $table->timestamp('sent_at')->nullable()->index();
                $table->timestamps();

                $table->index(['tenant_id', 'status', 'scheduled_at'], 'sap_log_tenant_status_sched_idx');
                $table->index(['account_id', 'blog_post_id'], 'sap_log_acc_post_idx');
                $table->index(['account_id', 'status', 'sent_at'], 'sap_log_acc_status_sent_idx');
            });
        }
    }

    /**
     * Self-healing runtime guard: ensures all 3 tables exist before admin requests hit them,
     * returning a structured status instead of ever throwing an unhandled HTTP 500.
     *
     * @return array{ready: bool, created: bool, error: ?string}
     */
    public static function ensureTablesExist(): array
    {
        if (self::tableReady()) {
            return ['ready' => true, 'created' => false, 'error' => null];
        }

        try {
            self::createSchemaTables();

            if (self::tableReady()) {
                return ['ready' => true, 'created' => true, 'error' => null];
            }

            return ['ready' => false, 'created' => false, 'error' => 'Social autopost tables could not be verified after creation attempt.'];
        } catch (Throwable $e) {
            Log::error('SocialAutopostSetting::ensureTablesExist failed: '.$e->getMessage());

            return ['ready' => false, 'created' => false, 'error' => $e->getMessage()];
        }
    }

    public static function forTenant(?int $tenantId = null): self
    {
        $tid = $tenantId ?? (function_exists('current_tenant_id') ? (int) (current_tenant_id() ?: 1) : 1);

        if (! self::tableReady()) {
            $boot = self::ensureTablesExist();
            if (! $boot['ready']) {
                return self::makeDefault($tid);
            }
        }

        $existing = self::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tid)
            ->first();

        if ($existing) {
            $changed = false;
            if (preg_match('/KenyaCars|CarReviews|AutoImport|BuyCarsKenya|UsedCars|CarsForSale|VehicleMarket|KRAImport|NTSA|Voitures|KenyaAutoDeals/i', (string) $existing->default_hashtags)) {
                $existing->default_hashtags = '#ITServices #Software #Cloud #Cybersecurity #Remitova';
                $changed = true;
            }
            if (preg_match('/automotive|cars? for sale|vehicle imports?|dealership|NTSA|KRA import|voitures|kenya auto deals|votara/i', (string) $existing->default_caption_template)) {
                $existing->default_caption_template = SocialPlatformCatalog::DEFAULT_CAPTION_TEMPLATE;
                $changed = true;
            }
            if ($changed) $existing->save();

            return $existing;
        }

        try {
            return self::query()
                ->withoutGlobalScope(TenantScope::class)
                ->create(self::defaultAttributes($tid));
        } catch (QueryException $e) {
            // Recover gracefully from concurrent insert race condition (SQLSTATE 23000 / 1062)
            $raced = self::query()
                ->withoutGlobalScope(TenantScope::class)
                ->where('tenant_id', $tid)
                ->first();
            if ($raced) {
                return $raced;
            }
            Log::error('SocialAutopostSetting::forTenant create failed: '.$e->getMessage());

            return self::makeDefault($tid);
        }
    }
}
