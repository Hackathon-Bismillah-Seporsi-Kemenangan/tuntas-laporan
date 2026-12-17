# PRD — Tuntas Laporan

> Dashboard *social listening* dan kanal aduan warga untuk Pemerintah Kabupaten Jember: mengubah keluhan warga di media sosial maupun laporan web langsung menjadi informasi terstruktur yang bisa ditindaklanjuti oleh Bupati dan OPD.

| | |
|---|---|
| Produk | **Tuntas Laporan** (sebelumnya *SuaraJember*) |
| Wilayah target | Kabupaten Jember, Jawa Timur (31 kecamatan, 14 OPD) |
| Status | MVP Berjalan (Laravel 13) |

---

## 1. Latar Belakang

Banyak warga Jember lebih memilih "curhat" di media sosial daripada melapor lewat kanal resmi. Akibatnya:

- Keluhan **tersebar** di banyak platform (TikTok, Instagram, Threads) dan **cepat tenggelam**.
- Pemkab **tidak punya kapasitas** untuk memantau ribuan postingan per hari secara manual.
- Isu baru diketahui **setelah viral**, sehingga respons bersifat reaktif.
- Tidak ada data agregat yang menjawab: *"Masalah apa yang paling banyak dikeluhkan, di kecamatan mana, dan apakah makin parah?"*

Konteks lokal Jember yang relevan:
- Masyarakat **Pandalungan**: campuran bahasa Indonesia, Jawa, dan Madura, sehingga pencarian kata kunci biasa sering meleset.
- Rawan bencana hidrometeorologi (banjir, longsor).
- Wilayah luas dengan 31 kecamatan, sehingga ketimpangan layanan antarwilayah perlu terlihat.

## 2. Problem Statement

> Bupati, Diskominfo, dan OPD Kabupaten Jember tidak memiliki cara yang cepat, terstruktur, dan menjaga privasi untuk memantau keluhan warga di media sosial dan menindaklanjutinya secara terpusat.

## 3. Tujuan & Non-Tujuan

### Tujuan MVP (Terimplementasi)
1. Mengumpulkan postingan dan komentar publik terkait Jember dari **3 platform** (TikTok, Instagram, Threads) serta menyediakan **kanal aduan web langsung** (`/aduan`).
2. Mengklasifikasikan postingan secara otomatis dengan AI lokal: **keluhan atau bukan, judul, ringkasan, kategori, urgensi (1–5), skor keyakinan & keaslian, lokasi (kecamatan/desa), dan OPD terkait**.
3. Menjaga kualitas dan keamanan tampilan lewat **gate tinjauan**: keputusan otomatis untuk video ramai (`VideoDecision`) dan antrean verifikasi/koreksi petugas untuk laporan teks (`/tinjauan`).
4. Menyajikan **dashboard** berisi ringkasan eksekutif (`/ringkasan`), feed laporan & panel detail (`/laporan`), peta sebaran/kepadatan 31 kecamatan (`/peta`), dan pengelompokan isu (`/isu`).
5. Melacak tindak lanjut isu (`baru` → `diteruskan` → `ditangani` → `selesai`) beserta catatan petugas, serta pelacakan privat untuk aduan web (`/aduan/lacak`).

### Non-Tujuan (di luar cakupan)
- Identifikasi atau profiling individu pengkritik. **Dilarang secara desain.**
- Membalas postingan warga di media sosial secara otomatis.
- Aplikasi mobile native (warga mengakses `/aduan` via browser mobile/PWA-friendly).

## 4. Persona

| Persona | Kebutuhan | Bentuk output |
|---|---|---|
| **Bupati** | Gambaran besar dan isu prioritas periode ini | Halaman `/ringkasan` (KPI, ringkasan, volume 7/30 hari, top 5 isu, peta mini) |
| **Staf Diskominfo / Humas** | Memantau, memverifikasi/mengoreksi AI, dan meneruskan keluhan | Halaman `/tinjauan`, `/tinjauan/aduan`, `/laporan`, `/peta`, `/isu`, dan tombol **Perbarui** |
| **Kepala OPD** | Keluhan sesuai bidangnya + lokasi | Filter per kategori/kecamatan di `/laporan` dan per OPD di `/isu` *(role login terpisah per OPD: pasca-MVP)* |
| **Warga Jember (Guest)** | Menyampaikan keluhan langsung dengan foto/lokasi dan melacak progres tanpa akun | Halaman `/aduan`, `/aduan/diterima`, `/aduan/lacak`, plus notifikasi email opsional |

## 5. Fitur & Requirement Fungsional

### F1. Pengumpulan Data Sosial Media (`crawl:*`)
- Mengambil postingan dan komentar publik dari TikTok, Instagram, dan Threads melalui Apify (`App\Console\Commands\Crawl*`).
- Deduplikasi berdasarkan `(platform, platform_post_id)` dan update metrik engagement tanpa membuang status `processed` jika teks tidak berubah.
- **Video Attention Gate (`VideoTrend`):** Video dengan engagement rendah ditahan (`processed = false`) dan tidak diambil komentarnya sampai perhatian publik naik pada crawl berikutnya.

### F2. Pemrosesan & AI (`pipeline:classify`, `pipeline:decide-videos`, `pipeline:cluster`)
- Prefilter teks terlalu pendek / hanya emoji (termasuk setelah menghapus placeholder PII).
- **Masking data pribadi (`Privacy`):** menyensor `@username`, nomor HP, dan NIK sebelum teks dikirim ke LLM maupun disimpan ke `posts`, serta meng-hash `author_handle` dengan `AUTHOR_HASH_SALT`.
- Klasifikasi oleh LLM OpenAI-compatible (`App\Services\Llm`, default lokal `qwen/qwen3.5-9b`) dengan JSON schema strict, `temperature = 0`, fallback server, dan caching hasil (`classification_cache`).
- Validasi ketat terhadap enum `Category` (8 kategori), `Urgency` (1–5), 31 `kecamatan`, dan 14 `opd` di `config/jember.php`.
- **Pengelompokan isu (`ClusterPosts`):** menggabungkan `Post::approved()` dengan kategori (selain `lainnya`) dan `kecamatan` yang sama menjadi satu `Issue` terbuka.

### F3. Gate Tinjauan & Tindak Lanjut Petugas (`/tinjauan`, `/isu`, `/laporan`)
- **Non-video:** masuk antrean `/tinjauan` (`pending`), dapat dikoreksi, disetujui (`approved`), ditolak dengan alasan wajib (`rejected`), atau dibuka ulang (`buka-ulang`).
- **Video:** diputuskan otomatis oleh `VideoDecision` (ramai + urgensi ≥ 4 + confidence ≥ 0,75; atau 3× ambang ramai dengan urgensi ≥ 3).
- **Tautan sumber on-demand:** URL asli (yang mengandung handle penulis) hanya diakses via `/laporan/{post}/sumber` atau `/tinjauan/{post}/sumber`, tidak pernah dirender di HTML daftar.
- **Tindak lanjut:** ubah status laporan (`PATCH /laporan/{post}/status`) dan status/catatan isu (`POST /isu/{issue}/catatan`).

### F4. Kanal Aduan Warga Langsung (`/aduan`, `/aduan/lacak`, `/tinjauan/aduan`)
- Formulir publik tanpa akun dengan peta interaktif Leaflet, geolokasi perangkat, pembacaan EXIF GPS foto di browser, dan pengisian manual.
- Idempoten per `submission` UUID, rate-limited, PII-masked, dan foto di-re-encode tanpa EXIF melalui GD (`ComplaintPhoto`).
- Warga memperoleh kode pelacakan `TTTT-BBHH-XXXX` (tanggal masuk + 4 karakter acak, mis. `2026-1217-K7QX`) dan opsional email notifikasi saat diterima & selesai.
- Petugas meninjau aduan web di `/tinjauan/aduan` (dengan filter status `diterima` → `ditinjau` → `ditangani` → `selesai`), mengisi kategori/OPD/isu terkait, serta menulis pesan progres untuk pelapor.

### F5. Dashboard & Pembaruan Latar Belakang
- `/ringkasan`, `/laporan`, `/peta` (mode titik & kepadatan GeoJSON 31 kecamatan), `/isu`, dan tombol **Perbarui** (`RefreshData` job dengan batas harian `refresh_daily_limit = 3` dan opsi hentikan proses).

### Backlog Pasca-MVP (Belum Diimplementasikan)
- Deteksi lonjakan otomatis (spike detection) dan notifikasi bot Telegram.
- Ringkasan eksekutif naratif oleh LLM & ekspor laporan mingguan PDF.
- Clustering berbasis embedding vektor untuk memisahkan sub-masalah berbeda dalam kategori & kecamatan yang sama.
- Integrasi `citizen_reports` ke agregasi statistik/peta dashboard utama serta role akses terpisah per OPD.

## 6. Privasi, Etika & Hukum

1. **Hanya data publik atau aduan sukarela.** Tidak mengakses akun privat atau grup tertutup.
2. **Anonimisasi.** `author_handle` mentah hanya ada di `raw_posts`. Dashboard memakai `author_hash` dan `text_masked`. Foto aduan web disimpan di disk privat tanpa EXIF dan hanya bisa diakses petugas login.
3. **Prinsip UU No. 27/2022 (PDP):** minimisasi data, pembatasan tujuan, enkripsi email pelapor (`encrypted` cast), dan tidak ada fitur pencarian berdasarkan nama/akun warga.
4. **Transparansi AI:** skor keyakinan dan keaslian ditampilkan, serta setiap klasifikasi teks melewati verifikasi dan koreksi manusia sebelum tayang.
