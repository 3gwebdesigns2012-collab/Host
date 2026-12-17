<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Immutable Admin / Security Audit Logs
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 120)->index(); // user.banned, listing.approved, sms.sent, settings.updated
            $table->string('auditable_type', 120)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->string('description', 500)->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['auditable_type', 'auditable_id']);
        });

        // Fraud / Flagged Listing & User Reports
        Schema::create('fraud_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained('listings')->cascadeOnDelete();
            $table->foreignId('reported_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('reason', 120);
            $table->text('details')->nullable();
            $table->string('status', 32)->default('open')->index(); // open, reviewing, resolved, dismissed
            $table->text('admin_notes')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        // Direct Buyer <-> Dealer Messages
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->nullable()->constrained('listings')->nullOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('receiver_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['receiver_id', 'read_at']);
        });

        // Coupons, Payouts, Trade-In Valuations, Finance Applications, Price History, Recently Viewed
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 48)->unique();
            $table->enum('discount_type', ['percentage', 'fixed'])->default('percentage');
            $table->decimal('discount_value', 10, 2);
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 8)->default('KES');
            $table->string('method', 32)->default('mpesa_b2c'); // mpesa_b2c, bank_transfer
            $table->string('destination', 120); // phone or bank account
            $table->string('reference', 120)->nullable()->unique();
            $table->string('status', 32)->default('pending')->index(); // pending, approved, paid, rejected
            $table->text('notes')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trade_in_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone', 32);
            $table->string('make', 80);
            $table->string('model', 80);
            $table->year('year');
            $table->unsignedInteger('mileage');
            $table->string('condition', 32)->default('good'); // excellent, good, fair
            $table->string('registration_number', 32)->nullable();
            $table->decimal('estimated_min', 15, 2)->nullable();
            $table->decimal('estimated_max', 15, 2)->nullable();
            $table->string('target_vehicle')->nullable();
            $table->string('status', 32)->default('new');
            $table->timestamps();
        });

        Schema::create('finance_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained('listings')->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone', 32);
            $table->string('employment_type', 48)->default('employed'); // employed, self_employed, business, diaspora
            $table->decimal('monthly_income', 14, 2);
            $table->decimal('vehicle_price', 15, 2);
            $table->decimal('deposit_amount', 15, 2);
            $table->unsignedTinyInteger('tenure_months')->default(48);
            $table->string('preferred_bank', 80)->nullable();
            $table->boolean('is_islamic_murabaha')->default(false);
            $table->string('status', 32)->default('submitted')->index();
            $table->timestamps();
        });

        Schema::create('listing_price_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->decimal('old_price', 15, 2)->nullable();
            $table->decimal('new_price', 15, 2);
            $table->timestamp('recorded_at')->useCurrent();
        });

        Schema::create('inspection_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained('listings')->nullOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone', 32);
            $table->string('vehicle_details');
            $table->string('county', 80)->default('Nairobi');
            $table->date('preferred_date')->nullable();
            $table->string('provider', 64)->default('AA Kenya');
            $table->string('status', 32)->default('pending');
            $table->timestamps();
        });

        // RBAC Roles & Permissions tables (for /admin/roles & /admin/permissions)
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 48)->unique();
            $table->string('name', 80);
            $table->string('description', 300)->nullable();
            $table->boolean('is_system')->default(true);
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('group', 48)->index();
            $table->string('name', 120);
            $table->timestamps();
        });

        Schema::create('role_permission', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_permission');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('inspection_requests');
        Schema::dropIfExists('listing_price_histories');
        Schema::dropIfExists('finance_applications');
        Schema::dropIfExists('trade_in_requests');
        Schema::dropIfExists('payouts');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('fraud_reports');
        Schema::dropIfExists('audit_logs');
    }
};
