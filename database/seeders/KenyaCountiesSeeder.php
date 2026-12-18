<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Seeder 1: All 47 official Kenyan counties with IEBC codes (001–047), capitals, regions & coordinates.
 */
class KenyaCountiesSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $counties = [
            ['001', 'Mombasa', 'Mombasa', 'Coast', -4.0435, 39.6682],
            ['002', 'Kwale', 'Kwale', 'Coast', -4.1816, 39.4606],
            ['003', 'Kilifi', 'Kilifi', 'Coast', -3.6305, 39.8499],
            ['004', 'Tana River', 'Hola', 'Coast', -1.4993, 40.0334],
            ['005', 'Lamu', 'Lamu', 'Coast', -2.2717, 40.9020],
            ['006', 'Taita-Taveta', 'Mwatate', 'Coast', -3.3161, 38.4850],
            ['007', 'Garissa', 'Garissa', 'North Eastern', -0.4532, 39.6461],
            ['008', 'Wajir', 'Wajir', 'North Eastern', 1.7471, 40.0573],
            ['009', 'Mandera', 'Mandera', 'North Eastern', 3.9366, 41.8670],
            ['010', 'Marsabit', 'Marsabit', 'Eastern', 2.3284, 37.9899],
            ['011', 'Isiolo', 'Isiolo', 'Eastern', 0.3556, 37.5833],
            ['012', 'Meru', 'Meru', 'Eastern', 0.0463, 37.6559],
            ['013', 'Tharaka-Nithi', 'Kathwana', 'Eastern', -0.2965, 37.7238],
            ['014', 'Embu', 'Embu', 'Eastern', -0.5388, 37.4596],
            ['015', 'Kitui', 'Kitui', 'Eastern', -1.3670, 38.0106],
            ['016', 'Machakos', 'Machakos', 'Eastern', -1.5177, 37.2634],
            ['017', 'Makueni', 'Wote', 'Eastern', -1.8041, 37.6203],
            ['018', 'Nyandarua', 'Ol Kalou', 'Central', -0.2643, 36.3788],
            ['019', 'Nyeri', 'Nyeri', 'Central', -0.4197, 36.9511],
            ['020', 'Kirinyaga', 'Kerugoya', 'Central', -0.4989, 37.2803],
            ['021', "Murang'a", "Murang'a", 'Central', -0.7210, 37.1526],
            ['022', 'Kiambu', 'Kiambu', 'Central', -1.1714, 36.8356],
            ['023', 'Turkana', 'Lodwar', 'Rift Valley', 3.1191, 35.5973],
            ['024', 'West Pokot', 'Kapenguria', 'Rift Valley', 1.2389, 35.1119],
            ['025', 'Samburu', 'Maralal', 'Rift Valley', 1.0968, 36.6980],
            ['026', 'Trans Nzoia', 'Kitale', 'Rift Valley', 1.0157, 35.0062],
            ['027', 'Uasin Gishu', 'Eldoret', 'Rift Valley', 0.5143, 35.2698],
            ['028', 'Elgeyo-Marakwet', 'Iten', 'Rift Valley', 0.6703, 35.5081],
            ['029', 'Nandi', 'Kapsabet', 'Rift Valley', 0.2039, 35.1050],
            ['030', 'Baringo', 'Kabarnet', 'Rift Valley', 0.4919, 35.7430],
            ['031', 'Laikipia', 'Rumuruti', 'Rift Valley', 0.0167, 37.0667],
            ['032', 'Nakuru', 'Nakuru', 'Rift Valley', -0.3031, 36.0800],
            ['033', 'Narok', 'Narok', 'Rift Valley', -1.0783, 35.8601],
            ['034', 'Kajiado', 'Kajiado', 'Rift Valley', -1.8524, 36.7768],
            ['035', 'Kericho', 'Kericho', 'Rift Valley', -0.3689, 35.2863],
            ['036', 'Bomet', 'Bomet', 'Rift Valley', -0.7813, 35.3416],
            ['037', 'Kakamega', 'Kakamega', 'Western', 0.2827, 34.7519],
            ['038', 'Vihiga', 'Mbale', 'Western', 0.0816, 34.7229],
            ['039', 'Bungoma', 'Bungoma', 'Western', 0.5635, 34.5606],
            ['040', 'Busia', 'Busia', 'Western', 0.4608, 34.1115],
            ['041', 'Siaya', 'Siaya', 'Nyanza', 0.0612, 34.2881],
            ['042', 'Kisumu', 'Kisumu', 'Nyanza', -0.0917, 34.7680],
            ['043', 'Homa Bay', 'Homa Bay', 'Nyanza', -0.5273, 34.4571],
            ['044', 'Migori', 'Migori', 'Nyanza', -1.0634, 34.4731],
            ['045', 'Kisii', 'Kisii', 'Nyanza', -0.6817, 34.7667],
            ['046', 'Nyamira', 'Nyamira', 'Nyanza', -0.5633, 34.9358],
            ['047', 'Nairobi', 'Nairobi', 'Nairobi', -1.2921, 36.8219],
        ];

        $rows = [];
        foreach ($counties as [$code, $name, $capital, $region, $lat, $lng]) {
            $rows[] = [
                'code' => $code,
                'name' => $name,
                'slug' => Str::slug($name),
                'capital' => $capital,
                'region' => $region,
                'latitude' => $lat,
                'longitude' => $lng,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('counties')->insertOrIgnore($rows);
        $this->command?->info('KenyaCountiesSeeder: seeded '.count($rows).' counties.');
    }
}
