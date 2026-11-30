# PRD — SuaraJember (nama sementara)

> Dashboard *social listening* untuk Pemerintah Kabupaten Jember: mengubah keluhan warga di media sosial menjadi informasi yang bisa ditindaklanjuti oleh Bupati dan OPD.

| | |
|---|---|
| Versi | 0.1 (MVP lomba) |
| Durasi pengerjaan | 7 hari |
| Tim | 3 orang (Data, AI/Backend, Frontend/Produk) |
| Wilayah target | Kabupaten Jember, Jawa Timur (31 kecamatan) |
| Status | Draft |

---

## 1. Latar Belakang

Banyak warga Jember lebih memilih "curhat" di media sosial daripada melapor lewat kanal resmi (portal pengaduan Pemkab, LAPOR!). Akibatnya:

- Keluhan **tersebar** di banyak platform (Threads, TikTok, Instagram, X) dan **cepat tenggelam**.
- Pemkab **tidak punya kapasitas** untuk memantau ribuan postingan per hari secara manual.
- Isu baru diketahui **setelah viral**, sehingga respons bersifat reaktif.
- Tidak ada data agregat yang menjawab: *"Masalah apa yang paling banyak dikeluhkan, di kecamatan mana, dan apakah makin parah?"*

Konteks lokal Jember yang relevan:
- Masyarakat **Pandalungan**: campuran bahasa Indonesia, Jawa, dan Madura, sehingga NLP standar sering gagal.
- Rawan bencana hidrometeorologi (banjir, longsor). Contohnya, status tanggap darurat bencana pernah ditetapkan pada Februari 2026.
- Wilayah luas dengan 31 kecamatan, sehingga ketimpangan layanan antarwilayah perlu terlihat.

## 2. Problem Statement

> Bupati dan OPD Kabupaten Jember tidak memiliki cara yang cepat dan terstruktur untuk mengetahui keluhan warga di media sosial: apa masalahnya, di mana lokasinya, seberapa mendesak, dan dinas mana yang bertanggung jawab.

## 3. Tujuan & Non-Tujuan

### Tujuan MVP
1. Mengumpulkan postingan publik terkait Jember dari minimal **2 platform** (target 4).
2. Mengklasifikasikan postingan secara otomatis: **keluhan atau bukan, kategori, sentimen, urgensi, lokasi (kecamatan), dan OPD terkait**.
3. Menyajikan **dashboard** berisi tren, top isu, dan peta per kecamatan.
4. Menghasilkan **ringkasan eksekutif mingguan** otomatis untuk Bupati.
5. Mendeteksi **lonjakan isu** (spike) dan mengirim notifikasi.

### Non-Tujuan (di luar MVP)
- Identifikasi atau profiling individu pengkritik. **Dilarang secara desain.**
- Membalas postingan warga secara otomatis.
- Integrasi resmi ke sistem internal Pemkab (SP4N-LAPOR!, e-office).
- Aplikasi mobile native.

## 4. Persona

| Persona | Kebutuhan | Frekuensi | Bentuk output |
|---|---|---|---|
| **Bupati** | Gambaran besar, isu prioritas, bahan keputusan | Mingguan / saat ada lonjakan | Ringkasan 1 halaman + notifikasi |
| **Staf Diskominfo / Humas** | Memantau, memverifikasi, meneruskan ke OPD | Harian | Dashboard lengkap + feed keluhan |
| **Kepala OPD** (PU, DLH, Dinkes, dll.) | Keluhan sesuai bidangnya + lokasi | Harian / mingguan | Tampilan terfilter per OPD |

## 5. User Stories

| ID | Sebagai… | Saya ingin… | Agar… | Prioritas |
|---|---|---|---|---|
| US-01 | Bupati | melihat 5 isu teratas minggu ini | tahu apa yang harus diprioritaskan | P0 |
| US-02 | Bupati | membaca ringkasan mingguan dalam bahasa sederhana | tidak perlu membuka banyak grafik | P0 |
| US-03 | Staf Diskominfo | melihat peta keluhan per kecamatan | tahu wilayah mana yang paling bermasalah | P0 |
| US-04 | Staf Diskominfo | memfilter keluhan berdasarkan kategori, platform, tanggal, dan kecamatan | bisa menelusuri isu tertentu | P0 |
| US-05 | Staf Diskominfo | melihat contoh postingan (sudah dianonimkan) dari tiap isu | bisa memverifikasi isunya nyata | P0 |
| US-06 | Staf Diskominfo | menerima notifikasi jika ada lonjakan isu | bisa merespons sebelum viral | P1 |
| US-07 | Kepala OPD | melihat keluhan yang hanya terkait dinas saya | fokus ke tanggung jawab saya | P1 |
| US-08 | Staf Diskominfo | menandai status isu (baru → diteruskan → ditangani → selesai) | progres tindak lanjut terlacak | P1 |
| US-09 | Staf Diskominfo | mengoreksi kategori atau lokasi hasil AI | data makin akurat | P2 |
| US-10 | Bupati | mengunduh laporan PDF | bisa dibawa ke rapat | P2 |

P0 = wajib ada saat demo · P1 = sangat diharapkan · P2 = jika ada waktu

## 6. Fitur & Requirement Fungsional

### F1. Pengumpulan Data (Crawler)
- FR-1.1 Mengambil postingan publik berdasarkan **daftar keyword** (lihat `TAXONOMY.md`): nama daerah, kecamatan, landmark, dan akun lokal populer.
- FR-1.2 Setiap platform punya **adapter** terpisah dengan output skema seragam (`RawPost`).
- FR-1.3 Menyimpan: id platform, teks/caption, waktu, URL, metrik engagement, tipe media, dan komentar teratas (jika tersedia).
- FR-1.4 Mendukung **mode impor** (CSV/JSONL) agar demo tetap jalan walau crawler diblokir.
- FR-1.5 Deduplikasi berdasarkan id platform dan kemiripan teks.

### F2. Pemrosesan & AI
- FR-2.1 Normalisasi teks: slang, singkatan, emoji, dan kata Jawa/Madura umum.
- FR-2.2 **Masking data pribadi** sebelum disimpan di tabel olahan: username, nomor HP, NIK, dan nama orang.
- FR-2.3 Klasifikasi oleh LLM dengan output JSON terstruktur:
  - `is_relevant` (benar-benar soal Jember?)
  - `is_complaint` (keluhan/aspirasi atau bukan?)
  - `category` dan `subcategory`
  - `sentiment` (negatif / netral / positif)
  - `urgency` (1–5)
  - `location_text`, `kecamatan`, `desa` (jika ada)
  - `opd` (dinas terkait)
  - `summary` (1 kalimat)
- FR-2.4 Geocoding berbasis **gazetteer** Jember (kecamatan, desa, landmark).
- FR-2.5 **Pengelompokan isu** (clustering): postingan serupa digabung menjadi satu "isu", misalnya "Jalan rusak di Jl. X, Kec. Y".
- FR-2.6 **Deteksi lonjakan**: volume keluhan per kategori × kecamatan dibandingkan baseline 7 hari.

### F3. Dashboard
- FR-3.1 **Halaman Ringkasan (Bupati)**: KPI (total keluhan, % negatif, isu urgen), top 5 isu, ringkasan AI, dan tren 30 hari.
- FR-3.2 **Peta**: choropleth 31 kecamatan dengan filter per kategori.
- FR-3.3 **Feed Keluhan**: daftar dengan filter (kategori, platform, kecamatan, urgensi, tanggal).
- FR-3.4 **Detail Isu**: ringkasan, jumlah postingan, sebaran lokasi, contoh postingan anonim, tautan sumber, dan status tindak lanjut.
- FR-3.5 **Tampilan per OPD**.

### F4. Notifikasi & Laporan
- FR-4.1 Bot Telegram (untuk demo) mengirim alert lonjakan dan ringkasan mingguan.
- FR-4.2 Ekspor laporan mingguan (PDF/Markdown).

### F5. Tindak Lanjut (P1)
- FR-5.1 Status isu: `baru`, `diteruskan`, `ditangani`, `selesai`.
- FR-5.2 Catatan dan riwayat perubahan status.

## 7. Requirement Non-Fungsional

| Aspek | Target MVP |
|---|---|
| Latensi pipeline | Postingan baru tampil di dashboard < 30 menit setelah di-crawl |
| Akurasi klasifikasi keluhan | ≥ 80% pada 200 data uji berlabel manual |
| Akurasi kategori | ≥ 70% (macro-F1) |
| Akurasi lokasi (kecamatan) | ≥ 60% dari postingan yang menyebut lokasi |
| Volume demo | ≥ 2.000 postingan, ≥ 500 keluhan teridentifikasi |
| Performa dashboard | Halaman utama < 3 detik |
| Biaya LLM | < Rp200.000 untuk seluruh masa lomba (gunakan model kecil + batching) |
| Bahasa UI | Bahasa Indonesia |

## 8. Privasi, Etika & Hukum

Bagian ini adalah **nilai jual** produk, bukan sekadar catatan kaki.

1. **Hanya data publik.** Tidak mengakses akun privat atau grup tertutup.
2. **Anonimisasi.** Dashboard menampilkan isu, bukan identitas. Username di-hash, dan wajah di thumbnail tidak ditampilkan.
3. **Prinsip UU No. 27/2022 (PDP)**: minimisasi data, pembatasan tujuan (hanya untuk perbaikan layanan publik), dan retensi terbatas (data mentah dihapus setelah 90 hari).
4. **Anti-penyalahgunaan.** Tidak ada fitur pencarian berdasarkan nama orang, tidak ada daftar "akun pengkritik", dan log audit untuk setiap akses detail.
5. **Kepatuhan platform.** Tim memeriksa ToS tiap platform dan aturan lomba sebelum crawling. Gunakan API resmi atau penyedia data jika memungkinkan, dan siapkan dataset cadangan.
6. **Transparansi AI.** Setiap hasil klasifikasi bisa dikoreksi manusia, dan skor keyakinan ditampilkan.

## 9. Metrik Keberhasilan

**Untuk lomba (demo):**
- Seluruh alur berjalan end-to-end: crawl → klasifikasi → dashboard → notifikasi.
- Bisa menunjukkan ≥ 3 isu nyata di Jember yang terdeteksi otomatis, beserta lokasinya.
- Hasil evaluasi akurasi tertulis (tabel precision/recall).

**Untuk produk (jika dipakai Pemkab):**
- Waktu dari keluhan muncul sampai diketahui OPD: dari hitungan hari menjadi < 24 jam.
- Persentase isu yang ditindaklanjuti.
- Penurunan volume keluhan pada kategori yang sudah ditangani.

## 10. Risiko & Mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Crawler diblokir / API tidak tersedia | Tinggi | Adapter modular, mode impor CSV, dataset cadangan dikumpulkan di Hari 1–2 |
| LLM salah klasifikasi bahasa Jawa/Madura | Sedang | Few-shot examples lokal, kamus slang, evaluasi + perbaikan prompt |
| Lokasi tidak terdeteksi | Sedang | Gazetteer landmark lokal, fallback "Jember (umum)" |
| Biaya LLM membengkak | Rendah | Pre-filter keyword sebelum LLM, batching, model kecil, cache |
| Juri menganggap alat ini untuk pengawasan warga | Tinggi | Bagian privasi kuat, demo fitur anonimisasi, narasi "mendengar, bukan mengawasi" |
| Waktu 7 hari tidak cukup | Tinggi | Prioritas P0 ketat, freeze fitur di Hari 5 |

## 11. Asumsi & Pertanyaan Terbuka

- [ ] Platform mana yang realistis diakses dalam 7 hari? Putuskan di Hari 1 (lihat `ARCHITECTURE.md` §3).
- [ ] Apakah aturan lomba mengizinkan scraping, atau harus memakai data dummy/API resmi?
- [ ] Provider LLM yang dipakai? Pastikan ada kredit/API key.
- [ ] Apakah ada kontak di Diskominfo Jember untuk validasi kebutuhan? Ini nilai plus besar untuk pitching.
- [ ] Nama produk final.

## 12. Skenario Demo (3–5 menit)

1. **Hook**: tampilkan postingan TikTok viral tentang jalan rusak di Jember. "Bupati tahu dari mana? Biasanya setelah viral."
2. **Halaman Ringkasan**: "Minggu ini ada 312 keluhan. Isu teratas: jalan rusak di Kec. X."
3. **Peta**: klik kecamatan untuk melihat detail isu dan contoh postingan (anonim).
4. **Alert live**: picu lonjakan dan tunjukkan notifikasi masuk ke Telegram.
5. **Ringkasan AI** untuk Bupati.
6. **Privasi**: tunjukkan bahwa username tidak bisa dilihat.
7. **Penutup**: akurasi, biaya operasional per bulan, dan rencana pengembangan.
