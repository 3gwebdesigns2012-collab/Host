<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        foreach ([
            'listing_access.show_fraud_disclaimer' => ['service_safety.show_notice', 'Show service safety notice', 'boolean', '1'],
            'listing_access.fraud_disclaimer_text' => ['service_safety.notice_text', 'Service safety notice copy', 'string', 'Service information and indicative prices are subject to confirmation. Review the agreed scope, provider details and payment terms before authorizing work.'],
        ] as $oldKey => [$newKey, $label, $type, $default]) {
            $old = DB::table('settings')->where('key', $oldKey)->first();
            $newExists = DB::table('settings')->where('key', $newKey)->exists();
            if (! $newExists) {
                DB::table('settings')->insert([
                    'group' => 'service_safety',
                    'key' => $newKey,
                    'value' => $old?->value ?? $default,
                    'type' => $type,
                    'is_encrypted' => false,
                    'is_public' => true,
                    'label' => $label,
                    'description' => $label,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        DB::table('settings')->where('key', 'like', 'listing_access.%')->delete();
    }

    public function down(): void
    {
        // The old listing-access settings belong to the retired marketplace and are not restored.
    }
};
