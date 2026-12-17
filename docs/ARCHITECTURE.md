# ARCHITECTURE — Tuntas Laporan

## 1. Gambaran Umum

**Tuntas Laporan** adalah aplikasi monolitik **Laravel 13** yang menggabungkan dua kanal masukan keluhan warga Kabupaten Jember:
1. **Social listening** dari postingan dan komentar publik TikTok, Instagram, dan Threads melalui Apify + klasifikasi AI lokal.
2. **Aduan Warga langsung** melalui formulir web publik di halaman utama (`/`; tautan lama `/aduan` dialihkan) dengan pelacakan privat (`/aduan/lacak`).

```
┌───────────────────────────┐       ┌──────────────────────────────────┐
│ Crawler Apify (paralel)   │       │ Kanal Warga Web                  │
│ crawl:tiktok / instagram  │       │ GET / · POST /aduan · /lacak     │
│ / threads                 │       └────────────────┬─────────────────┘
└─────────────┬─────────────┘                        │
              ▼                                      ▼
     ┌─────────────────┐                   ┌────────────────────┐
     │    raw_posts    │                   │  citizen_reports   │
     │ (author_handle  │                   │  & updates         │
     │  mentah + raw)  │                   │ (code_hash, media) │
     └────────┬────────┘                   └─────────┬──────────┘
              ▼                                      │
┌──────────────────────────────────────────┐         │
│ Pipeline Artisan (`pipeline:classify`)   │         │
│ 1. VideoTrend gate (metrik video ramai)  │         │
│ 2. Prefilter teks substantif             │         │
│ 3. Privacy::mask (@user, HP, NIK)        │         │
│ 4. Llm::classify (JSON schema strict)    │         │
│    + cache (`classification_cache`)      │         │
│ 5. VideoDecision (auto-approve/reject)   │         │
│ 6. ClusterPosts (`pipeline:cluster`)     │         │
└─────────────────────┬────────────────────┘         │
                      ▼                              ▼
             ┌──────────────────┐         ┌──────────────────────┐
             │ posts & issues   │         │ /tinjauan/aduan      │
             │ + issue_notes    │         │ (tindak lanjut web)  │
             └────────┬─────────┘         └──────────────────────┘
                      ▼
┌────────────────────────────────────────────────────────────────┐
│ Dashboard Petugas (Laravel Blade + Tailwind CSS v4 + Leaflet)  │
│ /ringkasan · /laporan · /peta · /isu · /tinjauan · /perbarui   │
└────────────────────────────────────────────────────────────────┘
```

## 2. Tech Stack

| Lapisan | Pilihan | Catatan |
|---|---|---|
| Backend & Web | Laravel 13 (PHP 8.3+), Blade | Monolit full-stack dengan `routes/web.php` |
| Frontend & Build | Tailwind CSS v4, Vite 8, Vanilla JS | Tanpa SPA framework terpisah |
| Peta | Leaflet (`1.9.4`) + GeoJSON (`public/geo/jember-kecamatan.geojson`) + `exifr` | Choropleth kepadatan, marker per kecamatan, dan baca GPS foto di `/aduan` |
| Database | PostgreSQL | Relasional (`raw_posts`, `posts`, `issues`, `citizen_reports`, dll.) |
| Queue & Background Job | Laravel Queue (`database` driver) + `Concurrency` | Job `App\Jobs\RefreshData` untuk tombol **Perbarui** |
| Crawler | Apify (`App\Services\Apify`) | Actor TikTok, Instagram, dan Threads |
| AI / LLM | OpenAI-compatible API (`App\Services\Llm`) | Default lokal LM Studio / Ollama (`qwen/qwen3.5-9b`), mendukung server fallback |
| Pengujian & Format | Pest 5, Laravel Pint, Node test runner | `php artisan test`, `./vendor/bin/pint --test`, `node --test` |

## 3. Strategi Sumber Data

- **TikTok, Instagram, Threads:** Diambil paralel via Apify (`crawl:tiktok`, `crawl:instagram`, `crawl:threads`). Lihat detail actor, opsi CLI, dan biaya di [docs/CRAWLER.md](CRAWLER.md).
- **Video Attention Gate (`App\Services\VideoTrend`):** Video dengan metrik di bawah ambang `config/jember.php` (`video_trending`) tetap disimpan di `raw_posts` (`processed = false`) dan tidak memanggil permintaan komentar maupun LLM sampai metriknya naik pada crawl berikutnya.
- **Kanal Warga Langsung (`/`, tautan lama `/aduan` dialihkan):** Warga dapat mengirim aduan tanpa akun. Lokasi dapat dipilih dari peta interaktif (dengan `districtAtPoint`), GPS perangkat, EXIF GPS foto (dibaca di browser dengan `exifr`), atau input manual `kecamatan` + `landmark`; peta baru bisa digeser/zoom setelah tombol **Gunakan lokasi saya** ditekan. Foto opsional di-re-encode menjadi WebP/JPEG tanpa EXIF melalui GD (`App\Services\ComplaintPhoto`). Video opsional (maks 25 MB, 60 detik) dikompres ke MP4 H.264 720p tanpa metadata dengan ffmpeg (`App\Services\ComplaintVideo`). Semua media disimpan di disk privat `local`. Detail alur: [docs/ADUAN-WARGA.md](ADUAN-WARGA.md).

## 4. Skema Data

Migrasi di `database/migrations/` adalah sumber kebenaran skema database:

- **`users`**: Akun petugas/administrator dashboard.
- **`raw_posts`**: Data mentah hasil crawler, satu baris per postingan/komentar (`platform` + `platform_post_id` unik, `parent_post_id` untuk komentar). Isi: `author_handle`, `text`, `url`, `media_type`, `location_name` (tag lokasi dari platform), `posted_at`. Metrik publik (`likes`, `comments`, `shares`, `views`) diperbarui setiap crawl. Status pipeline: `crawled_at`, `processed`. **Hanya tabel ini** yang boleh menyimpan `author_handle` mentah dan `url` sumber.
- **`classification_cache`**: Cache hasil LLM berdasarkan SHA-256 dari versi prompt + skema JSON + teks yang sudah disamarkan + konteks komentar + tag lokasi (`key`, `result`).
- **`posts`**: Laporan keluhan terklasifikasi dan aman tampil, maksimal satu per `raw_post_id`. Asal: `platform`, `author_hash`, `posted_at`. Hasil AI: `title`, `summary`, `text_masked`, `category`, `urgency`, `opd`, `confidence`, `authenticity`. Lokasi: `kecamatan`, `desa`, `location_precision`. Tinjauan: `review_status`, `reviewed_by`, `reviewed_at`, `review_note`. Tindak lanjut: `status`, `issue_id`. Metrik (like, komentar, dll.) tidak disalin; dibaca dari `raw_posts` agar selalu terbaru.
- **`issues`** & **`issue_notes`**: Pengelompokan keluhan terbuka berdasarkan `category` + `kecamatan` (`title`, `category`, `kecamatan`, `opd`, `status`), beserta riwayat perubahan status dan catatan tindak lanjut (`issue_id`, `user_id`, `status`, `body`).
- **`citizen_reports`** & **`citizen_report_updates`**: Aduan langsung warga dari `/` (`code_hash` = SHA-256 kode pelacakan, `kecamatan`, `landmark`, `description`, `photo_path`, `video_path`, `email` terenkripsi untuk notifikasi, `category`, `opd`, `issue_id`, `status`) dan riwayat pembaruan yang dilihat warga di `/aduan/lacak` (`citizen_report_id`, `status`, `message`).

### Aturan Privasi & Gate Tinjauan
- **`App\Services\Privacy`:** Menyensor `@username` → `@[pengguna]`, nomor HP Indonesia → `[nomor HP]`, dan NIK 16 digit → `[NIK]` sebelum teks dikirim ke LLM maupun disimpan ke `posts` / `citizen_reports`. `author_handle` di-hash memakai `AUTHOR_HASH_SALT`.
- **Gate Tinjauan (`review_status`):**
  - Kandidat **non-video** masuk ke `/tinjauan` dengan status `pending`. Petugas dapat mengoreksi judul, ringkasan, kategori, urgensi, kecamatan, dan OPD lalu menyetujui (`approved`) atau menolak dengan catatan wajib (`rejected`), serta membuka ulang keputusan (`PATCH /tinjauan/{post}/buka-ulang`).
  - Kandidat **video** diputuskan otomatis oleh `App\Services\VideoDecision`: disetujui bila lolos ambang `video_trending`, `urgency >= 4` (atau `>= 3` jika perhatian mencapai `3×` ambang ramai), dan `confidence >= 0.75`. Video yang ditolak diperiksa ulang oleh `pipeline:decide-videos` saat perhatian publik naik.
  - Hanya `Post::approved()` yang tampil di `/ringkasan`, `/laporan`, `/peta`, `/isu`, dan `pipeline:cluster`.

## 5. Kontrak Klasifikasi LLM (`App\Services\Llm`)

Prompt disimpan di `resources/prompts/classify.md` dan diisi daftar resmi `Category`, 31 `kecamatan`, dan 14 `opd` dari `app/Enums/Category.php` dan `config/jember.php`.

- Pemanggilan menggunakan `temperature: 0` dan `response_format` `json_schema` (`strict: true`) dengan fallback server otomatis (`services.llm.fallback`).
- Postingan utama dikirim 1 per panggilan agar model 9B tidak terpengaruh item tetangga; komentar dikirim dalam batch (`--batch=10`).
- Setiap field hasil LLM divalidasi ulang di `ClassifyPosts::post()`: nilai di luar daftar resmi di-fallback aman (`Category::Lainnya`, `Urgency::Sedang`, `null`) agar pipeline tidak crash.

### Skala Urgensi (`App\Enums\Urgency`)
| Skor | Label | Contoh |
|---|---|---|
| 5 | Darurat | Banjir masuk rumah, jembatan putus, bahaya jiwa |
| 4 | Tinggi | Air PDAM mati berhari-hari, jalan utama rusak berat |
| 3 | Sedang | Lampu jalan mati, sampah menumpuk |
| 2 | Rendah | Antrean lama, gangguan minor |
| 1 | Saran | Aspirasi atau usulan umum |

## 6. Pengelompokan Isu & Tombol Perbarui

- **Clustering (`ClusterPosts` / `pipeline:cluster`):** Mengelompokkan `Post::approved()` yang belum memiliki `issue_id`, memiliki `kecamatan`, dan bukan kategori `lainnya` berdasarkan pasangan `(category, kecamatan)` ke `Issue` yang statusnya belum `selesai`.
- **Tombol Perbarui (`App\Jobs\RefreshData`):**
  1. Menjalankan `crawl:tiktok`, `crawl:instagram`, dan `crawl:threads` secara paralel (`--limit=10 --comments=10 --days=7`).
  2. Menjalankan `pipeline:classify` (yang memanggil `pipeline:cluster`).
  3. Menjalankan `pipeline:decide-videos`.
  - Dibatasi `refresh_daily_limit` (default `3` kali/hari WIB) dengan cache lock, progres polling di UI, dan dukungan pembatalan (`DELETE /perbarui`).

## 7. Daftar Rute Web (`routes/web.php`)

### Publik (Guest & Warga)
| Method | Path | Controller | Fungsi |
|---|---|---|---|
| GET | `/` | `CitizenReportController@create` | Formulir buat aduan warga (halaman utama) |
| GET | `/aduan` | Redirect | Dialihkan ke `/` |
| POST | `/aduan` | `CitizenReportController@store` | Simpan aduan (throttle `8,1`, idempoten per UUID) |
| GET | `/aduan/diterima` | `CitizenReportController@receipt` | Tampilkan kode pelacakan dari sesi |
| GET/POST | `/aduan/lacak` | `CitizenReportController@track` | Lacak riwayat aduan via kode privat (POST throttle `20,1`) |
| GET | `/aduan/{report}/video` | `CitizenReportController@video` | Stream video privat via signed URL 30 menit (`signed`) |
| GET/POST | `/login` | `LoginController` | Halaman & proses masuk petugas |

### Terautentikasi (`auth`)
| Method | Path | Controller | Fungsi |
|---|---|---|---|
| GET | `/ringkasan` | `RingkasanController@index` | KPI, ringkasan, volume 7/30 hari, top 5 isu, peta mini |
| GET | `/laporan` | `LaporanController@index` | Feed laporan terfilter + peta + panel detail |
| PATCH | `/laporan/{post}/status` | `LaporanController@updateStatus` | Ubah status tindak lanjut laporan |
| GET | `/laporan/{post}/sumber` | `LaporanController@source` | Redirect on-demand ke URL postingan asli |
| GET | `/peta` | `PetaController@index` | Peta interaktif 31 kecamatan (titik & kepadatan) |
| GET | `/isu` | `IsuController@index` | Daftar isu terkelompok + detail + riwayat catatan |
| POST | `/isu/{issue}/catatan` | `IsuController@storeNote` | Ubah status isu dan/atau tambah catatan |
| GET | `/tinjauan` | `ReviewController@index` | Antrean tinjauan laporan medsos (`pending`/`approved`/`rejected`) |
| PATCH | `/tinjauan/{post}` | `ReviewController@update` | Koreksi & setujui/tolak laporan medsos |
| PATCH | `/tinjauan/{post}/buka-ulang` | `ReviewController@reopen` | Kembalikan keputusan non-video ke antrean `pending` |
| GET | `/tinjauan/{post}/sumber` | `ReviewController@source` | Redirect on-demand ke sumber postingan untuk tinjauan |
| GET | `/tinjauan/aduan` | `CitizenReviewController@index` | Daftar & filter status aduan langsung dari web |
| PATCH | `/tinjauan/aduan/{report}` | `CitizenReviewController@update` | Perbarui status, kategori, OPD, isu terkait, dan pesan warga |
| GET | `/tinjauan/aduan/{report}/foto` | `CitizenReviewController@photo` | Stream foto aduan privat untuk petugas |
| GET | `/tinjauan/aduan/{report}/video` | `CitizenReviewController@video` | Stream video aduan privat untuk petugas |
| POST/GET/DELETE | `/perbarui` | `RefreshController` | Mulai, pantau progres, dan hentikan job `RefreshData` |
| POST | `/logout` | `LoginController@destroy` | Keluar dari sesi petugas |

## 8. Struktur Folder Utama

```
tuntas-laporan/
├── app/
│   ├── Console/Commands/    # crawl:tiktok, crawl:instagram, crawl:threads, pipeline:classify, pipeline:cluster, pipeline:decide-videos
│   ├── Enums/               # Category, PostStatus, ReviewStatus, Urgency
│   ├── Http/Controllers/    # Ringkasan, Laporan, Peta, Isu, Review, CitizenReport, CitizenReview, Refresh, Auth/Login
│   ├── Jobs/                # RefreshData
│   ├── Mail/                # CitizenReportReceived, CitizenReportCompleted
│   ├── Models/              # RawPost, Post, Issue, IssueNote, CitizenReport, CitizenReportUpdate, User
│   └── Services/            # Apify, Llm, Privacy, VideoTrend, VideoDecision, ComplaintPhoto, ComplaintVideo
├── config/jember.php        # Daftar 31 kecamatan + koordinat, 14 OPD, platform, ambang video & limit Perbarui
├── data/seed/               # Data seed JSONL (citizen_reports.jsonl)
├── database/
│   ├── factories/           # PostFactory, UserFactory
│   ├── migrations/          # Skema PostgreSQL
│   └── seeders/             # DatabaseSeeder
├── docs/                    # PRD.md, ARCHITECTURE.md, ADUAN-WARGA.md, CRAWLER.md, TODO.md, TASKS.md
├── public/geo/              # jember-kecamatan.geojson
├── resources/
│   ├── css/app.css          # Tailwind v4 + style komponen & Leaflet
│   ├── js/                  # app.js, aduan.js, complaint-map.js, district-at-point.js
│   ├── prompts/classify.md  # Prompt sistem klasifikasi AI
│   └── views/               # Blade views (ringkasan, laporan, peta, isu, review, aduan, auth, mail, components)
├── routes/web.php           # Rute publik & dashboard petugas
└── tests/                   # Pest (Unit, Feature) & Node JS tests (tests/js)
```
