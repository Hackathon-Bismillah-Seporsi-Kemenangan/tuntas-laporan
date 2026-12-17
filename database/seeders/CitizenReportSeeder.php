<?php

namespace Database\Seeders;

use App\Models\CitizenReport;
use Illuminate\Database\Seeder;

/**
 * Local demo complaints from the citizen form: 60 over the last 30 days, each with a GPS point inside its own
 * kecamatan (sampled from the same boundaries the maps draw) and a status timeline as officers would leave it.
 */
class CitizenReportSeeder extends Seeder
{
    /** [category, landmark (%s = kecamatan), description, OPD]. */
    private const COMPLAINTS = [
        ['jalan_jembatan', 'Depan SDN %s 02', 'Jalan di depan sekolah berlubang besar, anak-anak sering hampir jatuh waktu bersepeda.', 'Dinas PU Bina Marga dan Sumber Daya Air'],
        ['jalan_jembatan', 'Pertigaan dekat Pasar %s', 'Aspal ambles di pertigaan, kalau malam tidak kelihatan karena lampunya juga mati.', 'Dinas PU Bina Marga dan Sumber Daya Air'],
        ['jalan_jembatan', 'Jembatan gantung Dusun Krajan, %s', 'Tali sling jembatan gantung sudah berkarat dan papannya goyang.', 'Dinas PU Bina Marga dan Sumber Daya Air'],
        ['banjir_bencana', 'Gang Mawar RT 03, %s', 'Setiap hujan deras air selokan meluap masuk rumah, saluran tersumbat lumpur.', 'Dinas PU Cipta Karya'],
        ['banjir_bencana', 'Tebing belakang Balai Desa, %s', 'Tebing mulai retak dan longsor sedikit-sedikit, ada tiga rumah persis di bawahnya.', 'BPBD'],
        ['air_bersih', 'Perumahan blok C, %s', 'Air PDAM hanya mengalir tengah malam dan kecil sekali, sudah seminggu.', 'Perumda Air Minum Tirta Pandalungan'],
        ['air_bersih', 'Samping Masjid Al-Ikhlas, %s', 'Pipa induk bocor, air muncrat ke jalan dan tekanan di rumah warga jadi lemah.', 'Perumda Air Minum Tirta Pandalungan'],
        ['sampah_lingkungan', 'Lahan kosong timur lapangan, %s', 'Lahan kosong jadi tempat buang sampah liar, banyak lalat dan tikus.', 'Dinas Lingkungan Hidup'],
        ['sampah_lingkungan', 'TPS dekat terminal %s', 'Sampah tidak diangkut lima hari, sudah meluber ke bahu jalan.', 'Dinas Lingkungan Hidup'],
        ['kesehatan', 'Dusun Sumberan RT 07, %s', 'Banyak jentik nyamuk di genangan, dua anak tetangga kena DBD bulan ini.', 'Dinas Kesehatan'],
        ['layanan_publik', 'Kantor Kecamatan %s', 'Antrean pelayanan KK sangat lama, nomor antrean habis jam sembilan pagi.', 'Dispendukcapil'],
        ['ketertiban_umum', 'Alun-alun %s', 'Lampu taman alun-alun banyak yang mati, malam jadi gelap dan dipakai mabuk-mabukan.', 'Satpol PP'],
        ['ketertiban_umum', 'Perempatan jalan raya %s', 'Lampu lalu lintas mati, kendaraan saling serobot dan hampir terjadi tabrakan.', 'Dinas Perhubungan'],
    ];

    private const MESSAGES = [
        'ditinjau' => 'Aduan sedang diverifikasi petugas.',
        'ditangani' => 'Sudah diteruskan ke %s dan dijadwalkan untuk ditangani.',
        'selesai' => 'Penanganan selesai. Terima kasih atas laporannya.',
    ];

    public function run(): void
    {
        $faker = fake();
        $faker->seed(1712);
        $shapes = collect(json_decode(file_get_contents(public_path('geo/jember-kecamatan.geojson')), true)['features'])
            ->mapWithKeys(fn (array $feature) => [$feature['properties']['name'] => $feature['geometry']]);
        $kecamatan = collect(array_keys(config('jember.kecamatan')))
            ->filter(fn (string $name) => $shapes->has($name))
            ->flatMap(fn (string $name) => array_fill(0, DemoSeeder::BUSY[$name] ?? 1, $name))
            ->all();
        $codes = [];

        foreach (range(1, 60) as $i) {
            $place = $faker->randomElement($kecamatan);
            [$category, $landmark, $description, $opd] = $faker->randomElement(self::COMPLAINTS);
            [$lat, $lng] = self::pointIn($shapes[$place]);
            $created = now()->subMinutes($faker->numberBetween(30, 30 * 24 * 60));
            // Newer complaints are more likely still waiting; older ones have moved further.
            $step = min(3, $faker->numberBetween(0, 3) + ($created->lt(now()->subDays(14)) ? 1 : 0));
            $status = CitizenReport::STATUSES[$step];
            $code = $created->copy()->timezone('Asia/Jakarta')->format('Ymd').$faker->unique()->regexify('[2-9A-HJ-NP-Z]{4}');
            $codes[] = implode('-', str_split($code, 4));

            $report = CitizenReport::create([
                'code_hash' => hash('sha256', $code),
                'kecamatan' => $place,
                'landmark' => sprintf($landmark, $place),
                'latitude' => round($lat, 5),
                'longitude' => round($lng, 5),
                'description' => $description,
                // Officers set category and OPD while reviewing.
                'category' => $step > 0 ? $category : null,
                'opd' => $step > 1 ? $opd : null,
                'status' => $status,
                'created_at' => $created,
                'updated_at' => $created,
            ]);

            foreach (array_slice(CitizenReport::STATUSES, 0, $step + 1) as $n => $entry) {
                $report->updates()->create([
                    'status' => $entry,
                    'message' => isset(self::MESSAGES[$entry]) ? sprintf(self::MESSAGES[$entry], $opd) : null,
                    'created_at' => $created->copy()->addHours($n * $faker->numberBetween(4, 40))->min(now()),
                ]);
            }
        }

        $this->command?->info('Contoh kode lacak aduan: '.implode(', ', array_slice($codes, 0, 3)));
    }

    /**
     * A random point inside a GeoJSON Polygon or MultiPolygon: sample its bounding box until a point falls inside.
     *
     * @return array{0: float, 1: float} [lat, lng]
     */
    public static function pointIn(array $geometry): array
    {
        $rings = $geometry['type'] === 'MultiPolygon' ? array_merge(...$geometry['coordinates']) : $geometry['coordinates'];
        $all = array_merge(...$rings);
        [$minX, $maxX] = [min(array_column($all, 0)), max(array_column($all, 0))];
        [$minY, $maxY] = [min(array_column($all, 1)), max(array_column($all, 1))];

        for ($try = 0; $try < 500; $try++) {
            $x = fake()->randomFloat(6, $minX, $maxX);
            $y = fake()->randomFloat(6, $minY, $maxY);
            if (self::inside($rings, $x, $y)) {
                return [$y, $x];
            }
        }

        throw new \RuntimeException('No point found inside the kecamatan shape.');
    }

    /** Even-odd ray casting over every ring, so holes and multi-part shapes count correctly. */
    public static function inside(array $rings, float $x, float $y): bool
    {
        $in = false;
        foreach ($rings as $ring) {
            for ($i = 0, $j = count($ring) - 1; $i < count($ring); $j = $i++) {
                [$xi, $yi] = $ring[$i];
                [$xj, $yj] = $ring[$j];
                if (($yi > $y) !== ($yj > $y) && $x < ($xj - $xi) * ($y - $yi) / ($yj - $yi) + $xi) {
                    $in = ! $in;
                }
            }
        }

        return $in;
    }
}
