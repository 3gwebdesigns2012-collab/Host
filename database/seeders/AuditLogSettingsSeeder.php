<?php

namespace Database\Seeders;

use App\Models\SecurityAuditLog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Seeder 117 — Part 11: Genesis SHA-256 Hash-Chained Security Audit Entry.
 */
class AuditLogSettingsSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('security_audit_logs')) {
            return;
        }
        if (SecurityAuditLog::query()->count() === 0) {
            SecurityAuditLog::record(
                'system.audit_chain.initialized',
                'info',
                'platform',
                'genesis',
                null,
                ['algorithm' => 'sha256', 'retention_years' => 7, 'append_only' => true]
            );
        }
    }
}
