# TODO

Stack: **Laravel 13** (Blade + Tailwind CSS v4 + Vite 8 + Leaflet, PostgreSQL, Queue jobs).

## Status Fitur Saat Ini

| Area | Status | Implementasi |
|---|---|---|
| Crawler medsos (TikTok, Instagram, Threads) | ✅ Selesai | `App\Services\Apify`, `CrawlTikTok`, `CrawlInstagram`, `CrawlThreads` |
| Video attention gate & keputusan otomatis | ✅ Selesai | `VideoTrend`, `VideoDecision`, `DecidePendingVideos` |
| Masking PII & hash penulis | ✅ Selesai | `App\Services\Privacy` (`@username`, no. HP, NIK, `author_hash`) |
| Klasifikasi AI lokal + fallback + cache | ✅ Selesai | `App\Services\Llm`, `ClassifyPosts`, `classification_cache` |
| Pengelompokan isu (kategori + kecamatan) | ✅ Selesai | `ClusterPosts` (`pipeline:cluster`) |
| Dashboard Ringkasan, Laporan, Peta, Isu | ✅ Selesai | `RingkasanController`, `LaporanController`, `PetaController`, `IsuController` |
| GeoJSON 31 kecamatan + mode kepadatan | ✅ Selesai | `public/geo/jember-kecamatan.geojson`, `resources/js/app.js` |
| Gate tinjauan & koreksi AI (`/tinjauan`) | ✅ Selesai | `ReviewController` (`pending`/`approved`/`rejected`, buka ulang, link sumber on-demand) |
| Tombol Perbarui di latar belakang | ✅ Selesai | `RefreshController`, `App\Jobs\RefreshData` (progres live, stop, batas harian) |
| Kanal Aduan Warga langsung (`/aduan`, `/aduan/lacak`) | ✅ Selesai | `CitizenReportController`, `CitizenReviewController`, `ComplaintPhoto`, Mailables |
| Autentikasi petugas & rate limit | ✅ Selesai | `LoginController` |
| Pengujian otomatis | ✅ Selesai | Pest (`tests/Unit`, `tests/Feature` — 117 test) + JS (`tests/js`) |

---

## Backlog / Peningkatan Lanjutan

### Data & Pipeline AI
- [ ] Impor seed JSONL (`posts:import`) untuk dataset cadangan tanpa crawler live (saat ini baru tersedia `data/seed/citizen_reports.jsonl`).
- [ ] Evaluasi akurasi terukur terhadap 200 postingan berlabel manual (`labeled_200.jsonl`).
- [ ] Clustering berbasis embedding vektor untuk memisahkan masalah berbeda pada kategori & kecamatan yang sama.
- [ ] Deteksi lonjakan isu (spike detection) dan notifikasi otomatis (Telegram / email).
- [ ] Ringkasan eksekutif mingguan berbasis LLM & ekspor PDF.

### Integrasi & Akses
- [ ] Menggabungkan `citizen_reports` (Aduan Web) ke dalam metrik `/ringkasan`, marker `/peta`, dan statistik `Issue` (atau menyinkronkan statusnya).
- [ ] Pemisahan peran pengguna (`Bupati`, `Diskominfo`, `Kepala OPD` per instansi).
- [ ] Retensi otomatis `raw_posts` (penghapusan data mentah > 90 hari sesuai prinsip UU PDP).
- [ ] Scheduler berkala di `routes/console.php` untuk deployment produksi.
