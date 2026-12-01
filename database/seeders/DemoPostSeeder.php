<?php

namespace Database\Seeders;

use App\Enums\Category;
use App\Enums\PostStatus;
use App\Models\Post;
use Illuminate\Database\Seeder;

/**
 * Sample classified reports for building the dashboard before the AI pipeline exists.
 * Themes come from real TikTok crawl results; text is rewritten and anonymous.
 */
class DemoPostSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $samples = [
            // [title, text, category, urgency, kecamatan, desa, opd]
            ['Banjir setinggi satu meter merendam permukiman di Semboro.', 'Air masuk rumah sampai sepinggang, warga mengungsi ke balai desa. Mohon bantuan perahu.', Category::BanjirBencana, 5, 'Semboro', null, 'BPBD'],
            ['Jalan berlubang di depan Pasar Ambulu membahayakan pengendara.', 'Jalan depan Pasar Ambulu bolong parah, tadi ada motor hampir jatuh. Mohon segera diperbaiki sebelum ada korban.', Category::JalanJembatan, 4, 'Ambulu', 'Sumberejo', 'Dinas PU Bina Marga dan Sumber Daya Air'],
            ['Pasokan air bersih terhenti tiga hari di permukiman Kaliwates.', 'Sudah tiga hari air PDAM tidak mengalir, warga terpaksa beli air galon untuk mandi.', Category::AirBersih, 4, 'Kaliwates', null, 'Perumda Air Minum Tirta Pandalungan'],
            ['Jembatan penghubung antardesa di Puger mengalami kerusakan berat.', 'Jembatan kayu penghubung dua desa sudah miring dan papannya lepas, anak sekolah tetap lewat setiap hari.', Category::JalanJembatan, 4, 'Puger', 'Grenden', 'Dinas PU Bina Marga dan Sumber Daya Air'],
            ['Jalan berlubang di barat SMP 2 Tanggul kembali makan korban.', 'Lubang besar di depan ekspedisi barat SMP 2 Tanggul, sudah dua pengendara jatuh minggu ini.', Category::JalanJembatan, 4, 'Tanggul', null, 'Dinas PU Bina Marga dan Sumber Daya Air'],
            ['Air PDAM di Darungan hampir setahun tidak mengalir.', 'Kami tetap bayar tagihan tapi air hampir setahun tidak keluar di Darungan.', Category::AirBersih, 4, 'Tanggul', 'Darungan', 'Perumda Air Minum Tirta Pandalungan'],
            ['Antrean obat di RSD dr. Soebandi lebih dari tiga jam.', 'Antre obat dari pagi sampai siang, lansia banyak yang kelelahan menunggu.', Category::Kesehatan, 3, 'Patrang', null, 'Dinas Kesehatan'],
            ['Pedagang di Jl. Samanhudi membuat jalan kotor dan macet.', 'Pedagang mangkal sampai badan jalan, sampah berserakan dan bau pesing.', Category::KetertibanUmum, 2, 'Kaliwates', 'Jember Kidul', 'Satpol PP'],
            ['Angin puting beliung merobohkan atap pondok pesantren di Kencong.', 'Atap asrama santri roboh setelah angin kencang semalam, beberapa santri luka ringan.', Category::BanjirBencana, 5, 'Kencong', null, 'BPBD'],
            ['Angin kencang merusak rumah warga di Ledokombo.', 'Puluhan rumah rusak atapnya setelah angin kencang Senin malam.', Category::BanjirBencana, 5, 'Ledokombo', null, 'BPBD'],
            ['Jalan Balung arah Puger rusak parah menjelang musim mudik.', 'Banyak lubang di sepanjang jalan Balung ke Puger, berbahaya kalau malam.', Category::JalanJembatan, 4, 'Balung', null, 'Dinas PU Bina Marga dan Sumber Daya Air'],
            ['Jalan Sumberjo Glundengan berlubang besar.', 'Jalan desa berlubang besar dan tergenang saat hujan, sulit dilewati motor.', Category::JalanJembatan, 3, 'Wuluhan', 'Glundengan', 'Dinas PU Bina Marga dan Sumber Daya Air'],
            ['Warga Glundengan mengungsi karena rumah terendam.', 'Rumah terendam air setinggi lutut, seorang lansia tinggal sendiri butuh bantuan.', Category::BanjirBencana, 5, 'Wuluhan', 'Glundengan', 'BPBD'],
            ['Air PDAM di Gebang sering mati setiap malam.', 'Setiap jam enam malam air PDAM di sekitar Jl. Pattimura Gebang mati.', Category::AirBersih, 3, 'Patrang', 'Gebang', 'Perumda Air Minum Tirta Pandalungan'],
            ['Tarif parkir Pantai Papuma ditarik dua kali.', 'Pengunjung diminta bayar parkir di pintu masuk lalu ditarik lagi di dalam.', Category::LayananPublik, 2, 'Ambulu', 'Sumberejo', 'Dinas Pariwisata dan Kebudayaan'],
            ['Sampah menumpuk di sungai Patrang menyebabkan banjir.', 'Sampah rumah tangga menyumbat aliran sungai, air meluap ke jalan saat hujan deras.', Category::SampahLingkungan, 3, 'Patrang', null, 'Dinas Lingkungan Hidup'],
            ['Lampu jalan mati di sepanjang Jalan Mastrip.', 'Sudah dua minggu lampu jalan mati, rawan kecelakaan dan begal.', Category::JalanJembatan, 3, 'Sumbersari', null, 'Dinas Perhubungan'],
            ['Jalan baru diaspal sebulan sudah berlubang lagi di Tanggul.', 'Aspal baru sebulan sudah mengelupas dan berlubang, kualitasnya dipertanyakan.', Category::JalanJembatan, 3, 'Tanggul', null, 'Dinas PU Bina Marga dan Sumber Daya Air'],
            ['Sound horeg mengganggu warga hingga larut malam.', 'Suara sound system sangat keras sampai tengah malam, anak kecil ketakutan.', Category::KetertibanUmum, 2, 'Ajung', null, 'Satpol PP'],
            ['Antrean KTP elektronik di Dispendukcapil sangat lama.', 'Datang jam tujuh pagi baru dilayani jam dua siang.', Category::LayananPublik, 2, 'Kaliwates', null, 'Dispendukcapil'],
            ['Saluran irigasi jebol, sawah di Rambipuji kekeringan.', 'Saluran irigasi jebol sejak minggu lalu, sawah tidak dapat air.', Category::BanjirBencana, 3, 'Rambipuji', null, 'Dinas PU Bina Marga dan Sumber Daya Air'],
            ['Pembalakan hutan dikeluhkan memperparah banjir di Panti.', 'Hutan di atas desa dibuka untuk vila, setiap hujan deras air bercampur lumpur turun.', Category::SampahLingkungan, 3, 'Panti', null, 'Dinas Lingkungan Hidup'],
            ['Semoga taman kota di Sumbersari diperbanyak.', 'Usul taman kota ditambah untuk tempat bermain anak.', Category::LayananPublik, 1, 'Sumbersari', null, 'Dinas Lingkungan Hidup'],
            ['Jalan provinsi di Silo ditutup tanpa pemberitahuan.', 'Warga harus memutar jauh karena jalan ditutup tanpa rambu pengalihan.', Category::JalanJembatan, 3, 'Silo', null, 'Dinas Perhubungan'],
            ['Truk terguling di tanjakan Gumitir menutup jalan.', 'Truk bermuatan buah terguling, lalu lintas macet panjang.', Category::JalanJembatan, 4, 'Silo', 'Sidomulyo', 'Dinas Perhubungan'],
            ['Pelayanan Puskesmas Kalisat tutup lebih awal.', 'Puskesmas sudah tutup jam sebelas, warga yang datang disuruh kembali besok.', Category::Kesehatan, 2, 'Kalisat', null, 'Dinas Kesehatan'],
            ['Sampah pasar Tanjung tidak diangkut tiga hari.', 'Tumpukan sampah di belakang pasar menimbulkan bau dan lalat.', Category::SampahLingkungan, 3, 'Kaliwates', null, 'Dinas Lingkungan Hidup'],
            ['Jalan rusak di Gumukmas sulit dilalui ambulans.', 'Jalan utama desa hancur, ambulans kesulitan masuk saat ada warga sakit.', Category::JalanJembatan, 4, 'Gumukmas', null, 'Dinas PU Bina Marga dan Sumber Daya Air'],
            ['Air sumur warga Mayang tercemar limbah.', 'Air sumur berubah warna dan berbau sejak ada pabrik di dekat desa.', Category::SampahLingkungan, 4, 'Mayang', null, 'Dinas Lingkungan Hidup'],
            ['Keluhan bantuan sosial tidak tepat sasaran.', 'Banyak warga mampu dapat bantuan, yang tidak mampu malah tidak dapat.', Category::LayananPublik, 2, null, null, 'Dinas Sosial'],
            ['Banyak jalan berlubang di Jember tidak segera diperbaiki.', 'Hampir semua jalan kabupaten berlubang, mohon perhatian Pemkab.', Category::JalanJembatan, 3, null, null, 'Dinas PU Bina Marga dan Sumber Daya Air'],
        ];

        foreach ($samples as [$title, $text, $category, $urgency, $kecamatan, $desa, $opd]) {
            Post::factory()->create([
                'title' => $title,
                'text_masked' => $text,
                'category' => $category,
                'urgency' => $urgency,
                'status' => fake()->randomElement([PostStatus::Baru, PostStatus::Baru, PostStatus::Diteruskan, PostStatus::Ditangani]),
                'kecamatan' => $kecamatan,
                'desa' => $desa,
                'location_precision' => $kecamatan ? ($desa ? 'desa' : 'kecamatan') : null,
                'opd' => $opd,
            ]);
        }
    }
}
