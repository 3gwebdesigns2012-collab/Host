<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\County;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Seeder 2: Seeds 520+ Kenyan towns, suburbs, estates & trading centres across all 47 counties.
 */
class KenyaTownsSeeder extends Seeder
{
    public function run(): void
    {
        $counties = County::query()->get()->keyBy('name');
        if ($counties->isEmpty()) {
            $this->call(KenyaCountiesSeeder::class);
            $counties = County::query()->get()->keyBy('name');
        }

        $townMap = [
            'Nairobi' => [
                'Nairobi CBD', 'Westlands', 'Karen', 'Kilimani', 'Lavington', 'Kileleshwa', 'Runda', 'Muthaiga',
                'Gigiri', 'Spring Valley', 'Parklands', 'Upper Hill', 'Ngong Road', 'South B', 'South C',
                'Langata', 'Eastleigh', 'Kasarani', 'Roysambu', 'Zimmerman', 'Kahawa West', 'Kahawa Sukari',
                'Donholm', 'Buruburu', 'Umoja', 'Embakasi', 'Fedha', 'Imara Daima', 'Syokimau Border', 'Utawala',
                'Ruai', 'Njiru', 'Kayole', 'Komarock', 'Githurai 44', 'Pangani', 'Ngara', 'Hurlingham',
                'Riverside', 'Loresho', 'Kyuna', 'Nyari', 'Kitisuru', 'Rosslyn', 'Ridgeways', 'Garden Estate',
                'Thome', 'Mirema', 'Madaraka', 'Nairobi West', 'Highrise', 'Industrial Area', 'Mombasa Road', 'Kawangware',
            ],
            'Mombasa' => [
                'Mombasa CBD', 'Nyali', 'Bamburi', 'Shanzu', 'Kizingo', 'Tudor', 'Ganjoni', 'Changamwe',
                'Mikindani', 'Jomvu', 'Likoni', 'Mtwapa Creek', 'Kongowea', 'Kisauni', 'Mwembe Tayari',
                'Miritini', 'Port Reitz', 'Magongo', 'Buxton', 'Tononoka', 'Makupa', 'Shimanzi', 'Old Town', 'Bombolulu',
            ],
            'Kwale' => ['Kwale Town', 'Diani', 'Ukunda', 'Msambweni', 'Lunga Lunga', 'Kinango', 'Tiwi', 'Shimoni', 'Samburu Kwale', 'Matuga', 'Kombani', 'Gombato'],
            'Kilifi' => ['Kilifi Town', 'Malindi', 'Watamu', 'Mtwapa', 'Mariakani', 'Kaloleni', 'Mazeras', 'Gede', 'Vipingo', 'Kikambala', 'Bamba', 'Marafa', 'Magarini', 'Rabai', 'Takaungu'],
            'Tana River' => ['Hola', 'Garsen', 'Bura', 'Madogo', 'Kipini', 'Minjila', 'Tarassa', 'Bangale', 'Wenje'],
            'Lamu' => ['Lamu Old Town', 'Mpeketoni', 'Mokowe', 'Hindi', 'Witu', 'Faza', 'Shela', 'Kiunga', 'Kizingitini'],
            'Taita-Taveta' => ['Voi', 'Wundanyi', 'Mwatate', 'Taveta', 'Maungu', 'Bura Taita', 'Manyani', 'Mackinnon Road', 'Mgange', 'Werugha'],
            'Garissa' => ['Garissa Town', 'Dadaab', 'Masalani', 'Modogashe', 'Bura East', 'Balambala', 'Ijara', 'Hulugho', 'Liboi', 'Fafi'],
            'Wajir' => ['Wajir Town', 'Habaswein', 'Bute', 'Griftu', 'Tarbaj', 'Eldas', 'Buna', 'Diff', 'Hadado'],
            'Mandera' => ['Mandera Town', 'Elwak', 'Rhamu', 'Takaba', 'Banissa', 'Lafey', 'Kotulo', 'Fino'],
            'Marsabit' => ['Marsabit Town', 'Moyale', 'Laisamis', 'Loiyangalani', 'North Horr', 'Sololo', 'Maikona', 'Kargi', 'Merille'],
            'Isiolo' => ['Isiolo Town', 'Garbatulla', 'Merti', 'Kinna', 'Oldonyiro', 'Kula Mawe', 'Archers Post', 'Modogashe West'],
            'Meru' => ['Meru Town', 'Maua', 'Nkubu', 'Timau', 'Makutano', 'Chuka Border', 'Laare', 'Mikinduri', 'Kangeta', 'Kianjai', 'Githongo', 'Muthara', 'Kanyakine', 'Mitunguu'],
            'Tharaka-Nithi' => ['Chuka', 'Kathwana', 'Chogoria', 'Marimanti', 'Gatunga', 'Magutuni', 'Mitheru', 'Kibugua', 'Chiakariga'],
            'Embu' => ['Embu Town', 'Runyenjes', 'Siakago', 'Ishiara', 'Manyatta', 'Kiritiri', 'Makima', 'Karurina', 'Kianjokoma', 'Kivaa'],
            'Kitui' => ['Kitui Town', 'Mwingi', 'Mutomo', 'Kabati Kitui', 'Kwa Vonza', 'Zombe', 'Kyuso', 'Ikutha', 'Migwani', 'Tseikuru', 'Mutitu', 'Kanyangi'],
            'Machakos' => ['Machakos Town', 'Athi River', 'Mlolongo', 'Syokimau', 'Kangundo', 'Tala', 'Matuu', 'Kathiani', 'Mwala', 'Masii', 'Joska', 'Kamulu Border', 'Mavoko', 'Kinanie', 'Mitaboni', 'Yatta'],
            'Makueni' => ['Wote', 'Makindu', 'Emali', 'Sultan Hamud', 'Kibwezi', 'Mtito Andei', 'Tawa', 'Nunguni', 'Kilala', 'Kathonzweni', 'Kasikeu', 'Mbooni'],
            'Nyandarua' => ['Ol Kalou', 'Engineer', 'Nyahururu South', 'Mairo Inya', 'Ndunyu Njeru', 'Njabini', 'Magumu', 'Ol Joro Orok', 'Ndaragwa', 'Kipipiri', 'Shamata'],
            'Nyeri' => ['Nyeri Town', 'Karatina', 'Othaya', 'Naro Moru', 'Mweiga', 'Chaka', 'Mukurweini', 'Endarasha', 'Kiawara', 'Kiganjo', 'Kingongo', 'Skuta'],
            'Kirinyaga' => ['Kerugoya', 'Kutus', 'Sagana', 'Kagio', 'Wanguru', 'Mwea', 'Baricho', 'Kianyaga', 'Kimicha', 'Kagumo'],
            "Murang'a" => ["Murang'a Town", 'Kenol', 'Makuyu', 'Maragua', 'Kangema', 'Kandara', 'Kigumo', 'Kiria-ini', 'Kangari', 'Sabasaba', 'Kahuro', 'Kabati'],
            'Kiambu' => [
                'Kiambu Town', 'Thika', 'Ruiru', 'Kikuyu', 'Limuru', 'Juja', 'Karuri', 'Ruaka', 'Banana Hill',
                'Wangige', 'Kabete', 'Githunguri', 'Gatundu', 'Runda Border', 'Two Rivers', 'Membley',
                'Kahawa Wendani', 'Kinoo', 'Uthiru', 'Zambezi', 'Tigoni', 'Ndenderu', 'Gachie', 'Muchatha', 'Kimbo', 'Tatu City',
            ],
            'Turkana' => ['Lodwar', 'Kakuma', 'Lokichoggio', 'Lokichar', 'Kalokol', 'Lokori', 'Kainuk', 'Lorugum', 'Katilu'],
            'West Pokot' => ['Kapenguria', 'Makutano Pokot', 'Ortuma', 'Sigor', 'Chepareria', 'Kacheliba', 'Alale', 'Lomut'],
            'Samburu' => ['Maralal', 'Baragoi', 'Wamba', 'Archers Post South', 'Kisima', 'Suguta Marmar', 'South Horr', 'Lodosoit'],
            'Trans Nzoia' => ['Kitale', 'Kiminini', 'Endebess', 'Kwanza', 'Sibanga', 'Matisi', 'Saboti', 'Maili Saba', 'Cherangany', 'Kesogon'],
            'Uasin Gishu' => ['Eldoret CBD', 'Elgon View', 'Langas', 'Huruma Eldoret', 'Kapsoya', 'Kimumu', 'Annex', 'Pioneer', 'Moiben', 'Burnt Forest', 'Turbo', 'Ziwa', 'Soy', 'Cheptiret', 'Jua Kali'],
            'Elgeyo-Marakwet' => ['Iten', 'Kapsowar', 'Chepkorio', 'Flax', 'Tambach', 'Chesoi', 'Tot', 'Kapcherop', 'Bugar'],
            'Nandi' => ['Kapsabet', 'Nandi Hills', 'Mosoriot', 'Kabiyet', 'Lessos', 'Kobujoi', 'Kaiboi', 'Serem', 'Baraton', 'Chepterit'],
            'Baringo' => ['Kabarnet', 'Eldama Ravine', 'Marigat', 'Mogotio', 'Kabartonjo', 'Chemolingot', 'Tenges', 'Emining', 'Loruk'],
            'Laikipia' => ['Nanyuki', 'Nyahururu', 'Rumuruti', 'Doldol', 'Kinamba', 'Ol Moran', 'Sipili', 'Timau North', 'Wiyumiririe'],
            'Nakuru' => [
                'Nakuru CBD', 'Naivasha', 'Gilgil', 'Molo', 'Njoro', 'Mai Mahiu', 'Rongai', 'Subukia',
                'Salgaa', 'Elburgon', 'Bahati', 'Lanet', 'Milimani Nakuru', 'Section 58', 'Shabab',
                'Pipeline Nakuru', 'Free Area', 'Egerton', 'Olenguruone', 'Kuresoi', 'Kinungi', 'Karagita',
            ],
            'Narok' => ['Narok Town', 'Kilgoris', 'Suswa', 'Ntulele', 'Ololulunga', 'Mulot', 'Talek', 'Sekenani', 'Lolgorian', 'Nairagie Enkare', 'Ewaso Ngiro'],
            'Kajiado' => [
                'Kajiado Town', 'Kitengela', 'Ongata Rongai', 'Ngong', 'Kiserian', 'Namanga', 'Loitokitok',
                'Isinya', 'Bissil', 'Kimana', 'Mashuru', 'Magadi', 'Matasia', 'Oloolua', 'Kibiko', 'Sultan Hamud West',
            ],
            'Kericho' => ['Kericho Town', 'Litein', 'Londiani', 'Kipkelion', 'Sosiot', 'Kapsoit', 'Fort Ternan', 'Brooke', 'Roret', 'Kedowa', 'Chepseon'],
            'Bomet' => ['Bomet Town', 'Sotik', 'Longisa', 'Mulot West', 'Kaplong', 'Silibwet', 'Ndanai', 'Mogogosiek', 'Sigor Bomet', 'Chebunyo'],
            'Kakamega' => ['Kakamega Town', 'Mumias', 'Webuye Border', 'Malava', 'Butere', 'Lumakanda', 'Shianda', 'Khayega', 'Khwisero', 'Matunda', 'Navakholo', 'Shinyalu', 'Lurambi', 'Likuyani'],
            'Vihiga' => ['Mbale', 'Luanda', 'Chavakali', 'Majengo Vihiga', 'Kaimosi', 'Serem South', 'Emuhaya', 'Hamisi', 'Shamakhokho', 'Sabatia'],
            'Bungoma' => ['Bungoma Town', 'Webuye', 'Kimilili', 'Chwele', 'Malakisi', 'Kamukuywa', 'Sirisia', 'Kapsokwony', 'Naitiri', 'Tongaren', 'Bokoli', 'Mayanja', 'Lwakhakha'],
            'Busia' => ['Busia Town', 'Malaba', 'Nambale', 'Bumala', 'Port Victoria', 'Funyula', 'Amagoro', 'Adungosi', 'Butula', 'Matayos', 'Angurai'],
            'Siaya' => ['Siaya Town', 'Bondo', 'Ugunja', 'Yala', 'Usenge', 'Ukwala', 'Sega', 'Ndori', 'Akala', 'Boro', 'Asembo Bay', 'Madiany'],
            'Kisumu' => [
                'Kisumu CBD', 'Milimani Kisumu', 'Mamboleo', 'Kondele', 'Nyalenda', 'Mega City', 'Ahero',
                'Maseno', 'Muhoroni', 'Chemelil', 'Awasi', 'Kombewa', 'Katito', 'Kibos', 'Riat Hills', 'Dunga', 'Holo',
            ],
            'Homa Bay' => ['Homa Bay Town', 'Mbita', 'Oyugis', 'Kendu Bay', 'Ndhiwa', 'Sindo', 'Rodi Kopany', 'Rangwe', 'Karachuonyo', 'Magunga', 'Kadongo'],
            'Migori' => ['Migori Town', 'Isebania', 'Rongo', 'Awendo', 'Kehancha', 'Uriri', 'Sori', 'Macalder', 'Muhuru Bay', 'Nyatike', 'Kegonga', 'Ntimaru'],
            'Kisii' => ['Kisii Town', 'Ogembo', 'Suneka', 'Keroka', 'Nyamache', 'Marani', 'Keumbu', 'Kenyenya', 'Tabaka', 'Masimba', 'Mosocho', 'Igare'],
            'Nyamira' => ['Nyamira Town', 'Nyansiongo', 'Keroka North', 'Ekerenyo', 'Ikonge', 'Manga', 'Magombo', 'Kebirigo', 'Miruka', 'Rigoma'],
        ];

        $now = now();
        $rows = [];
        foreach ($townMap as $countyName => $towns) {
            $county = $counties->get($countyName);
            if (! $county) {
                continue;
            }
            foreach ($towns as $idx => $townName) {
                $offsetLat = (($idx % 7) - 3) * 0.018;
                $offsetLng = ((intdiv($idx, 7) % 7) - 3) * 0.018;
                $rows[] = [
                    'county_id' => $county->id,
                    'name' => $townName,
                    'slug' => Str::slug($townName),
                    'latitude' => round($county->latitude + $offsetLat, 7),
                    'longitude' => round($county->longitude + $offsetLng, 7),
                    'is_major_town' => $idx < 4,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('towns')->insertOrIgnore($chunk);
        }

        $this->command?->info('KenyaTownsSeeder: seeded '.count($rows).' towns across 47 counties.');
    }
}
