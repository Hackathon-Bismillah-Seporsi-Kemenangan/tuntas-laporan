<?php

namespace Database\Seeders;

use App\Enums\Category;
use App\Enums\PostStatus;
use App\Enums\ReviewStatus;
use App\Enums\Urgency;
use App\Models\Post;
use App\Models\RawPost;
use Illuminate\Database\Seeder;

/**
 * Local demo data: 180 plausible citizen reports over the last 30 days, spread over every kecamatan
 * (more in the town centre), with engagement numbers so "Paling ramai" and trending videos have something to sort.
 */
class DemoSeeder extends Seeder
{
    /** Per category: [title, text, OPD, typical urgency 1–5]. The kecamatan is appended to the title. */
    private const REPORTS = [
        'jalan_jembatan' => [
            ['Jalan berlubang makin lebar', 'Lubangnya makin lebar setelah hujan, kemarin ada pengendara motor jatuh. Mohon segera ditambal sebelum ada korban.', 'Dinas PU Bina Marga dan Sumber Daya Air', 4],
            ['Jembatan kayu penghubung dusun lapuk', 'Papan jembatan banyak yang patah, anak sekolah lewat sini tiap pagi. Warga takut jembatannya ambrol.', 'Dinas PU Bina Marga dan Sumber Daya Air', 5],
            ['Lampu jalan mati berminggu-minggu', 'Sudah dua minggu jalan gelap total, rawan kecelakaan dan begal kalau malam.', 'Dinas Perhubungan', 3],
            ['Aspal baru sudah mengelupas', 'Jalan baru diaspal tiga bulan lalu tapi sekarang sudah mengelupas di banyak titik.', 'Dinas PU Bina Marga dan Sumber Daya Air', 2],
        ],
        'banjir_bencana' => [
            ['Banjir setinggi lutut masuk rumah warga', 'Hujan deras sejak sore, air masuk ke rumah warga dan belum surut. Ada lansia yang perlu dievakuasi.', 'BPBD', 5],
            ['Tanggul sungai retak', 'Tanggul di pinggir sungai retak memanjang, kalau hujan deras lagi bisa jebol ke permukiman.', 'BPBD', 5],
            ['Longsor menutup jalan desa', 'Tanah longsor menutup separuh jalan, kendaraan roda empat tidak bisa lewat.', 'BPBD', 4],
            ['Pohon tumbang menimpa kabel listrik', 'Pohon besar tumbang karena angin kencang dan menimpa kabel, listrik di beberapa rumah padam.', 'BPBD', 4],
        ],
        'air_bersih' => [
            ['Air PDAM tidak mengalir tiga hari', 'Sudah tiga hari air tidak mengalir sama sekali, warga harus beli air galon untuk masak.', 'Perumda Air Minum Tirta Pandalungan', 4],
            ['Air keruh dan berbau', 'Air dari keran keruh kecokelatan dan berbau, tidak berani dipakai untuk minum.', 'Perumda Air Minum Tirta Pandalungan', 3],
            ['Pipa bocor di pinggir jalan', 'Pipa air bocor dan airnya terbuang ke jalan sejak minggu lalu.', 'Perumda Air Minum Tirta Pandalungan', 2],
            ['Sumur warga kering saat kemarau', 'Sumur-sumur warga mulai kering, mohon bantuan droping air bersih.', 'BPBD', 3],
        ],
        'sampah_lingkungan' => [
            ['Sampah menumpuk di TPS tidak diangkut', 'TPS sudah penuh dan sampah meluber ke jalan, baunya menyengat sampai ke rumah warga.', 'Dinas Lingkungan Hidup', 3],
            ['Sungai penuh sampah plastik', 'Aliran sungai tersumbat sampah plastik, kalau hujan airnya meluap.', 'Dinas Lingkungan Hidup', 3],
            ['Pembakaran sampah dekat permukiman', 'Ada yang rutin membakar sampah di lahan kosong, asapnya masuk ke rumah dan bikin sesak.', 'Dinas Lingkungan Hidup', 2],
            ['Usul tambah tempat sampah di taman', 'Taman ramai tiap sore tapi tempat sampahnya sedikit, jadi banyak sampah berserakan.', 'Dinas Lingkungan Hidup', 1],
        ],
        'kesehatan' => [
            ['Kasus demam berdarah bertambah', 'Beberapa tetangga kena DBD dalam seminggu ini, mohon segera fogging dan pemeriksaan jentik.', 'Dinas Kesehatan', 5],
            ['Antrean puskesmas sangat panjang', 'Antre dari subuh tapi baru dilayani siang, petugas pendaftaran hanya satu orang.', 'Dinas Kesehatan', 3],
            ['Stok obat di puskesmas kosong', 'Pasien disuruh beli obat sendiri di apotek karena stok di puskesmas habis.', 'Dinas Kesehatan', 3],
            ['Posyandu butuh timbangan baru', 'Timbangan bayi di posyandu sudah rusak, hasilnya tidak akurat.', 'Dinas Kesehatan', 1],
        ],
        'layanan_publik' => [
            ['Pengurusan KTP lama sekali', 'Sudah dua bulan rekam KTP tapi belum jadi, tiap ditanya jawabannya blangko habis.', 'Dispendukcapil', 2],
            ['Bansos tidak tepat sasaran', 'Warga yang mampu dapat bantuan, sementara janda lansia di sebelah rumah malah tidak terdata.', 'Dinas Sosial', 3],
            ['Sekolah rusak, atap kelas bocor', 'Atap dua ruang kelas bocor, kalau hujan murid dipindah ke teras.', 'Dinas Pendidikan', 4],
            ['Pelayanan kantor desa sering tutup', 'Kantor desa sering tutup di jam kerja, warga bolak-balik untuk urus surat.', 'Diskominfo', 2],
        ],
        'ketertiban_umum' => [
            ['Balap liar tiap malam minggu', 'Jalan dipakai balap liar sampai dini hari, berisik dan membahayakan pengguna jalan.', 'Satpol PP', 3],
            ['Pedagang memakai badan jalan', 'Lapak pedagang memakan separuh jalan, sering macet terutama sore hari.', 'Satpol PP', 2],
            ['Parkir liar di depan sekolah', 'Parkir liar di depan sekolah bikin macet saat jam antar jemput.', 'Dinas Perhubungan', 2],
            ['Lampu lalu lintas mati di perempatan', 'Lampu lalu lintas mati sejak kemarin, perempatan jadi semrawut dan rawan tabrakan.', 'Dinas Perhubungan', 4],
        ],
        'lainnya' => [
            ['Usul jalur sepeda di jalan utama', 'Banyak pelajar bersepeda ke sekolah, alangkah baiknya ada jalur sepeda yang aman.', 'Dinas Perhubungan', 1],
            ['Wisata air terjun kurang terawat', 'Akses jalan dan toilet di lokasi wisata rusak, pengunjung jadi sepi.', 'Dinas Pariwisata dan Kebudayaan', 2],
            ['Harga pupuk subsidi melambung', 'Petani kesulitan dapat pupuk subsidi, di kios harganya jauh di atas HET.', 'Dinas Tanaman Pangan, Hortikultura dan Perkebunan', 3],
            ['Sinyal internet hilang di desa', 'Sinyal seluler hampir tidak ada, anak sekolah susah ikut tugas daring.', 'Diskominfo', 2],
        ],
    ];

    /** The town centre gets more reports, as it would in practice. */
    public const BUSY = ['Kaliwates' => 6, 'Sumbersari' => 6, 'Patrang' => 5, 'Ambulu' => 2, 'Tanggul' => 2, 'Balung' => 2, 'Puger' => 2];

    public function run(): void
    {
        $faker = fake();
        $faker->seed(2026);
        $shapes = collect(json_decode(file_get_contents(public_path('geo/jember-kecamatan.geojson')), true)['features'])
            ->mapWithKeys(fn (array $feature) => [$feature['properties']['name'] => $feature['geometry']]);
        $kecamatan = collect(array_keys(config('jember.kecamatan')))->filter(fn (string $name) => $shapes->has($name))->flatMap(fn (string $name) => array_fill(0, self::BUSY[$name] ?? 1, $name))->all();

        foreach (range(1, 180) as $i) {
            $category = $faker->randomElement(Category::cases());
            [$title, $text, $opd, $urgency] = $faker->randomElement(self::REPORTS[$category->value]);
            $place = $faker->boolean(95) ? $faker->randomElement($kecamatan) : null;
            $platform = $faker->randomElement(array_keys(config('jember.platforms')));
            $postedAt = $faker->dateTimeBetween('-30 days');
            // Long-tailed reach: most posts get a few hundred views, a handful go viral.
            $views = (int) round(exp($faker->randomFloat(2, 5, 12.5)));
            // Each located report gets its own point inside its kecamatan, as a geotagged post would have.
            [$lat, $lng] = $place ? CitizenReportSeeder::pointIn($shapes[$place]) : [null, null];

            $raw = RawPost::create([
                'platform' => $platform,
                'platform_post_id' => "demo-{$i}",
                'text' => $text,
                'media_type' => $platform === 'tiktok' ? 'video' : $faker->randomElement(['image', 'text']),
                'location_name' => $place,
                'posted_at' => $postedAt,
                'views' => $views,
                'likes' => intdiv($views, $faker->numberBetween(12, 40)),
                'comments' => intdiv($views, $faker->numberBetween(60, 300)),
                'shares' => intdiv($views, $faker->numberBetween(80, 500)),
                'processed' => true,
            ]);

            Post::factory()->create([
                'raw_post_id' => $raw->id,
                'platform' => $platform,
                'title' => $place ? "{$title} di {$place}" : $title,
                'text_masked' => $text,
                'category' => $category,
                'urgency' => Urgency::from(max(1, min(5, $urgency + $faker->randomElement([-1, 0, 0, 0, 1])))),
                'status' => $faker->randomElement([...array_fill(0, 11, PostStatus::Baru), ...array_fill(0, 4, PostStatus::Diteruskan), ...array_fill(0, 3, PostStatus::Ditangani), PostStatus::Selesai, PostStatus::Selesai]),
                'review_status' => $faker->randomElement([...array_fill(0, 17, ReviewStatus::Approved), ReviewStatus::Pending, ReviewStatus::Pending, ReviewStatus::Rejected]),
                'kecamatan' => $place,
                'latitude' => $lat === null ? null : round($lat, 5),
                'longitude' => $lng === null ? null : round($lng, 5),
                'location_precision' => $place ? 'titik' : null,
                'opd' => $opd,
                'posted_at' => $postedAt,
            ]);
        }
    }
}
