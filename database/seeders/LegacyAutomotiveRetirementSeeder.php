<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Idempotently archives automotive public content while preserving rows and audit history. */
class LegacyAutomotiveRetirementSeeder extends Seeder
{
    public function run(): void
    {
        (new RemitovaSeeder)->retireLegacyPublicContent();
    }
}
