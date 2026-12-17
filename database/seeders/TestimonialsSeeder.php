<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Retires sample automotive testimonials without fabricating digital-service customer claims. */
class TestimonialsSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('testimonials') || ! Schema::hasColumn('testimonials', 'is_published')) {
            return;
        }

        // Scan both published and previously archived records: RemitovaSeeder may already have
        // unpublished a row, but its old copy should not remain as editable customer-facing content.
        $query = DB::table('testimonials');
        $query->where(function ($legacy): void {
            if (Schema::hasColumn('testimonials', 'vehicle_purchased')) {
                $legacy->whereNotNull('vehicle_purchased')->where('vehicle_purchased', '<>', '');
            }
            foreach (['name', 'role_or_city', 'quote'] as $column) {
                if (! Schema::hasColumn('testimonials', $column)) {
                    continue;
                }
                $legacy->orWhere(function ($matches) use ($column): void {
                    foreach (['%automotive%', '%vehicle%', '%cars%', '%dealership%', '%showroom%', '%NTSA%', '%test drive%', '%motor insurance%', '%auction%'] as $phrase) {
                        $matches->orWhere($column, 'like', $phrase);
                    }
                });
            }
        });

        $updates = ['is_published' => false];
        if (Schema::hasColumn('testimonials', 'is_featured')) {
            $updates['is_featured'] = false;
        }
        if (Schema::hasColumn('testimonials', 'name')) {
            $updates['name'] = 'Archived legacy testimonial';
        }
        if (Schema::hasColumn('testimonials', 'role_or_city')) {
            $updates['role_or_city'] = 'Retired during the Remitova transformation';
        }
        if (Schema::hasColumn('testimonials', 'vehicle_purchased')) {
            $updates['vehicle_purchased'] = null;
        }
        if (Schema::hasColumn('testimonials', 'quote')) {
            $updates['quote'] = 'This legacy marketplace testimonial has been retired. It is not a Remitova customer endorsement.';
        }
        if (Schema::hasColumn('testimonials', 'updated_at')) {
            $updates['updated_at'] = now();
        }
        $count = $query->update($updates);
        $this->command?->info("TestimonialsSeeder: archived and scrubbed {$count} legacy marketplace testimonials; no Remitova customer endorsements were fabricated.");
    }
}
