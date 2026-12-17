<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add-on domains, served: a verified domain resolves to its reseller and to one of that reseller's portals,
 * so the portal, the sign-in page, the console and the legal pages are answered from the reseller's own domain.
 *
 *  - sales_point_id  the portal this domain serves (null = the reseller's first active portal)
 *  - dns_status      pending | ok | mismatch — whether the domain points at the platform (CNAME or address)
 *  - ssl_status      pending | issued | failed — whether HTTPS answers with a valid certificate for the domain
 *  - live_at         first time the domain served its portal
 *  - suspended_at    set by the platform administrator; the domain then shows a notice instead of the portal
 *
 * acme_challenges lets an ACME client (acme.sh, certbot, the host's AutoSSL) answer HTTP-01 challenges through
 * the platform for verified domains only, so certificates can be issued without touching the web server config.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('custom_domains', function (Blueprint $t) {
            $t->foreignId('sales_point_id')->nullable()->after('reseller_id')->constrained('sales_points')->nullOnDelete();
            $t->string('dns_status', 20)->default('pending')->after('ssl_status');
            $t->timestamp('dns_checked_at')->nullable()->after('dns_status');
            $t->timestamp('live_at')->nullable()->after('dns_checked_at');
            $t->timestamp('suspended_at')->nullable()->after('live_at');
        });

        Schema::create('acme_challenges', function (Blueprint $t) {
            $t->id();
            $t->string('domain', 190);
            $t->string('token', 190)->unique();
            $t->text('key_authorization');
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
            $t->index('domain');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acme_challenges');
        Schema::table('custom_domains', function (Blueprint $t) {
            $t->dropConstrainedForeignId('sales_point_id');
            $t->dropColumn(['dns_status', 'dns_checked_at', 'live_at', 'suspended_at']);
        });
    }
};
