<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rebrand (NetBill → RemitOva): the website settings store the whole `brand` group as one JSON row,
 * so a group saved before the rename would keep showing the old name. Values that still equal the old
 * defaults are swapped for the new ones; anything the owner customised is left untouched.
 */
return new class extends Migration
{
    private const OLD = ['name' => 'NetBill', 'legal_name' => 'NetBill Kenya', 'wordmark_accent' => 'Bill'];
    private const NEW = ['name' => 'RemitOva', 'legal_name' => 'RemitOva Kenya', 'wordmark_accent' => 'Ova'];

    public function up(): void
    {
        if (! Schema::hasTable('platform_settings')) { return; }
        $row = DB::table('platform_settings')->where('group', 'brand')->first();
        if (! $row) { return; }
        $value = json_decode((string) $row->value, true);
        if (! is_array($value)) { return; }
        $changed = false;
        foreach (self::OLD as $key => $old) {
            if (($value[$key] ?? null) === $old) { $value[$key] = self::NEW[$key]; $changed = true; }
        }
        if ($changed) {
            DB::table('platform_settings')->where('group', 'brand')->update(['value' => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
        }
    }

    public function down(): void
    {
        // Brand copy is not rolled back: the owner's settings are theirs to keep.
    }
};
