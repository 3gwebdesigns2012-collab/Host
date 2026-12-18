<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('remitova_service_instances')) {
            Schema::create('remitova_service_instances', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('order_id')->nullable()->constrained('remitova_orders')->nullOnDelete();
                $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
                $table->foreignId('package_id')->nullable()->constrained('service_packages')->nullOnDelete();
                $table->foreignId('server_id')->nullable()->constrained('remitova_servers')->nullOnDelete();
                $table->string('name', 191);
                $table->string('domain', 253)->nullable()->index();
                $table->string('username', 120)->nullable();
                $table->string('status', 24)->default('pending')->index();
                $table->string('billing_cycle', 24)->default('one_time');
                $table->decimal('amount', 14, 2)->default(0);
                $table->string('currency', 3)->default('USD');
                $table->timestamp('next_due_at')->nullable()->index();
                $table->timestamp('last_provisioned_at')->nullable();
                $table->json('configuration')->nullable();
                $table->text('admin_note')->nullable();
                $table->text('credential_ciphertext')->nullable();
                $table->timestamp('credentials_viewed_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'status']);
            });
        }

        if (Schema::hasTable('remitova_invoices')) {
            if (! Schema::hasColumn('remitova_invoices', 'service_instance_id')) {
                Schema::table('remitova_invoices', function (Blueprint $table) {
                    $table->foreignId('service_instance_id')->nullable()->constrained('remitova_service_instances')->nullOnDelete();
                });
            }
            if (! Schema::hasColumn('remitova_invoices', 'billing_period_start')) {
                Schema::table('remitova_invoices', fn (Blueprint $table) => $table->date('billing_period_start')->nullable());
            }
            if (! Schema::hasColumn('remitova_invoices', 'billing_period_end')) {
                Schema::table('remitova_invoices', fn (Blueprint $table) => $table->date('billing_period_end')->nullable());
            }
        }

        if (Schema::hasTable('remitova_domains')) {
            if (! Schema::hasColumn('remitova_domains', 'tenant_id')) {
                Schema::table('remitova_domains', function (Blueprint $table) {
                    $table->foreignId('tenant_id')->nullable()->after('id')->constrained('tenants')->nullOnDelete();
                });
            }
            if (! Schema::hasColumn('remitova_domains', 'order_id')) {
                Schema::table('remitova_domains', function (Blueprint $table) {
                    $table->foreignId('order_id')->nullable()->after('user_id')->constrained('remitova_orders')->nullOnDelete();
                });
            }
            if (! Schema::hasColumn('remitova_domains', 'service_instance_id')) {
                Schema::table('remitova_domains', function (Blueprint $table) {
                    $table->foreignId('service_instance_id')->nullable()->constrained('remitova_service_instances')->nullOnDelete();
                });
            }
            if (! Schema::hasColumn('remitova_domains', 'nameservers')) {
                Schema::table('remitova_domains', fn (Blueprint $table) => $table->json('nameservers')->nullable());
            }
            if (! Schema::hasColumn('remitova_domains', 'privacy_protection')) {
                Schema::table('remitova_domains', fn (Blueprint $table) => $table->boolean('privacy_protection')->default(false));
            }
        }

        if (! Schema::hasTable('remitova_domain_pricing')) {
            Schema::create('remitova_domain_pricing', function (Blueprint $table) {
                $table->id();
                $table->string('tld', 20)->unique();
                $table->string('currency', 3)->default('USD');
                $table->decimal('registration_price', 14, 2)->default(0);
                $table->decimal('renewal_price', 14, 2)->default(0);
                $table->decimal('transfer_price', 14, 2)->default(0);
                $table->unsignedTinyInteger('min_years')->default(1);
                $table->boolean('is_active')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('remitova_domain_renewal_runs')) {
            Schema::create('remitova_domain_renewal_runs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('domain_id')->constrained('remitova_domains')->cascadeOnDelete();
                $table->foreignId('invoice_id')->constrained('remitova_invoices')->cascadeOnDelete();
                $table->date('for_expiry');
                $table->timestamps();
                $table->unique(['domain_id', 'for_expiry']);
            });
        }

        if (! Schema::hasTable('remitova_webhook_events')) {
            Schema::create('remitova_webhook_events', function (Blueprint $table) {
                $table->id();
                $table->string('provider', 60);
                $table->string('event_id', 191);
                $table->string('event_type', 120)->nullable();
                $table->string('status', 24)->default('received');
                $table->json('payload')->nullable();
                $table->timestamp('processed_at')->nullable();
                $table->timestamps();
                $table->unique(['provider', 'event_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('remitova_webhook_events');
        Schema::dropIfExists('remitova_domain_renewal_runs');
        Schema::dropIfExists('remitova_domain_pricing');
        if (Schema::hasTable('remitova_invoices')) {
            foreach (['service_instance_id', 'billing_period_start', 'billing_period_end'] as $column) {
                if (Schema::hasColumn('remitova_invoices', $column)) {
                    Schema::table('remitova_invoices', function (Blueprint $table) use ($column) {
                        if ($column === 'service_instance_id') $table->dropForeign([$column]);
                        $table->dropColumn($column);
                    });
                }
            }
        }
        if (Schema::hasTable('remitova_domains')) {
            foreach (['privacy_protection', 'nameservers', 'service_instance_id', 'order_id', 'tenant_id'] as $column) {
                if (Schema::hasColumn('remitova_domains', $column)) {
                    Schema::table('remitova_domains', function (Blueprint $table) use ($column) {
                        if (in_array($column, ['service_instance_id', 'order_id', 'tenant_id'], true)) {
                            $table->dropForeign([$column]);
                        }
                        $table->dropColumn($column);
                    });
                }
            }
        }
        Schema::dropIfExists('remitova_service_instances');
    }
};
