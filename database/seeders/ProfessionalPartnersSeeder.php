<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Preserve the partner workflow; RemitovaSeeder selectively retires automotive-only partner copy. */
class ProfessionalPartnersSeeder extends Seeder
{
    public function run(): void
    {
        // Partner onboarding is reusable for hosting, software, security and other IT providers.
        // Do not deactivate the entire directory: legacy automotive-only records are handled by
        // RemitovaSeeder::retireLegacyPublicContent() using their actual stored content.
    }
}
