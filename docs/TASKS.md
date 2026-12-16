# TASKS — Rencana 7 Hari (Arsip Rencana Awal)

> **Catatan:** File ini adalah catatan rencana sprint awal saat masih merencanakan stack Python/Next.js. Untuk status implementasi aktual pada arsitektur Laravel 13 saat ini, lihat [TODO.md](TODO.md) dan [ARCHITECTURE.md](ARCHITECTURE.md).

## Pembagian Peran

| Kode | Peran | Tanggung jawab utama |
|---|---|---|
| **A** | Data Engineer | Crawler, dataset seed, gazetteer/taksonomi, evaluasi data berlabel |
| **B** | AI & Backend | DB, pipeline, prompt LLM, clustering, spike, FastAPI, Telegram bot |
| **C** | Frontend & Produk | Dashboard Next.js, peta, desain UI, pitch deck, video demo |

> Semua orang ikut melabeli data evaluasi (Hari 2–3) dan latihan demo (Hari 6–7).

**Daily standup 15 menit** (pagi): kemarin apa, hari ini apa, ada blocker apa. Update checklist di file ini.

---

## Hari 1 — Fondasi & Keputusan Data
**Target akhir hari:** repo jalan, keputusan sumber data final, ≥ 300 postingan nyata terkumpul.

- [ ] **Semua**: baca PRD, sepakati nama produk, buat repo + struktur folder, `.env.example`
- [ ] **Semua**: cek aturan lomba soal penggunaan data media sosial
- [ ] **A**: tes akses tiap platform maks. 2 jam per platform → tulis hasilnya di `ARCHITECTURE.md` §3 (bisa / tidak / via apa)
- [ ] **A**: mulai kumpulkan seed data → `data/seed/*.jsonl` (skema `RawPost`)
- [ ] **A**: daftar akun info lokal Jember + hashtag yang paling aktif
- [ ] **B**: `docker-compose` Postgres + pgvector, model SQLAlchemy, migrasi awal, `seed_db.py` (kecamatan, OPD, kategori)
- [ ] **B**: `llm/client.py` + tes 1 panggilan klasifikasi
- [ ] **C**: setup Next.js + Tailwind + shadcn, layout dasar (sidebar: Ringkasan, Peta, Keluhan, Isu, OPD)
- [ ] **C**: cari GeoJSON batas kecamatan Jember, tes render di Leaflet

## Hari 2 — Pipeline v1
**Target:** data seed masuk DB → terklasifikasi → bisa di-query.

- [ ] **A**: seed data ≥ 1.500 postingan, dengan komentar dari akun info lokal
- [ ] **A**: `landmarks.json` (≥ 50 landmark) + `slang.json` (≥ 80 entri), validasi dengan penutur Jawa/Madura
- [ ] **A**: `crawlers/importer.py` + 1–2 adapter platform yang memungkinkan
- [ ] **B**: `normalize.py`, `dedupe.py`, `prefilter.py`, `pii.py` + unit test pii
- [ ] **B**: prompt `classify_v1.md` + few-shot dari `TAXONOMY.md` §5, `classify.py` dengan batching + validasi Pydantic + cache
- [ ] **B**: `geocode.py` (kecamatan/desa/landmark exact + fuzzy match)
- [ ] **C**: mock data JSON sesuai kontrak API → bangun halaman Ringkasan dengan data mock
- [ ] **Semua (sore)**: labeli manual 200 postingan → `data/eval/labeled_200.jsonl` (bagi rata ~70/orang)

## Hari 3 — AI Matang + API
**Target:** akurasi terukur, API lengkap, frontend mulai pakai API asli.

- [ ] **B**: `scripts/eval_classifier.py` → precision/recall per field, iterasi prompt ke `classify_v2`
- [ ] **B**: `embed.py` + `cluster.py` (gabung jadi isu) + judul/ringkasan isu via LLM
- [ ] **B**: FastAPI: `/summary`, `/trends`, `/map`, `/posts`, `/issues`, `/issues/{id}`
- [ ] **A**: jalankan pipeline penuh atas seluruh seed, cek hasil, kumpulkan kasus salah → kirim ke B untuk perbaikan prompt
- [ ] **A**: lanjut crawling berkala (agar data terbaru tetap masuk)
- [ ] **C**: halaman Peta (choropleth per kecamatan + filter kategori) + halaman Feed Keluhan

## Hari 4 — Fitur Lengkap P0 + P1
**Target:** semua P0 jalan dengan data asli.

- [ ] **B**: `spike.py` + tabel alerts + `notify/telegram.py`
- [ ] **B**: ringkasan eksekutif mingguan (LLM) → `/summary` dan `/report/weekly`
- [ ] **B**: `PATCH /issues/{id}/status` + `PATCH /posts/{id}` (koreksi manual)
- [ ] **A**: scheduler pipeline (tiap 30–60 menit) + endpoint `/admin/run-pipeline`
- [ ] **A**: siapkan **skenario lonjakan** untuk demo (batch postingan yang bisa diinjeksi untuk memicu alert)
- [ ] **C**: halaman Detail Isu (contoh postingan anonim, sebaran, status) + halaman per-OPD
- [ ] **C**: mulai kerangka pitch deck

## Hari 5 — Integrasi, Deploy & FEATURE FREEZE
**Target:** versi online yang bisa diakses juri. Setelah hari ini tidak ada fitur baru.

- [ ] **B + A**: deploy backend + DB, jalankan pipeline di server
- [ ] **C**: deploy frontend (Vercel), sambungkan ke API produksi
- [ ] **Semua**: uji end-to-end, catat bug di bagian "Bug" di bawah
- [ ] **A**: cek privasi: pastikan tidak ada username/nomor HP di UI dan API
- [ ] **C**: polish UI (empty/loading/error state, warna konsisten, responsif tablet)
- [ ] (Opsional jika waktu tersisa) P2: export PDF, analisis gambar thumbnail

## Hari 6 — Polish, Evaluasi & Materi Pitch
- [ ] **B**: tabel hasil evaluasi final untuk slide (akurasi per field, biaya per 1.000 postingan)
- [ ] **A**: statistik dataset (jumlah per platform, per kategori, per kecamatan) + 3 temuan isu nyata yang menarik
- [ ] **C**: pitch deck final (lihat struktur di bawah) + rekam video demo cadangan
- [ ] **Semua**: perbaiki bug kritis saja
- [ ] **Semua**: latihan demo ×2, catat waktu

## Hari 7 — Buffer & Submit
- [ ] Bugfix terakhir (hanya yang kritis)
- [ ] README final + link demo + video
- [ ] Latihan Q&A (lihat daftar pertanyaan di bawah)
- [ ] Submit **minimal 3 jam sebelum deadline**

---

## Struktur Pitch Deck (±10 slide)
1. Hook: postingan viral nyata soal Jember (anonim)
2. Masalah: keluhan tersebar, tenggelam, terlambat diketahui
3. Solusi: SuaraJember dalam 1 kalimat + screenshot
4. Cara kerja: diagram pipeline sederhana
5. Demo live
6. Keunggulan: bahasa Pandalungan, sampai level kecamatan, routing ke OPD, alur tindak lanjut
7. Privasi & etika: "mendengar, bukan mengawasi"
8. Hasil: akurasi, jumlah data, temuan isu nyata
9. Model keberlanjutan: biaya operasional per bulan, rencana replikasi ke kabupaten lain
10. Tim & roadmap

## Bank Pertanyaan Juri (siapkan jawaban)
- Apa bedanya dengan LAPOR! atau portal pengaduan Pemkab Jember?
- Legal tidak mengambil data dari medsos? Bagaimana dengan UU PDP?
- Bagaimana kalau dipakai untuk membungkam pengkritik?
- Seberapa akurat AI-nya untuk bahasa Jawa/Madura?
- Bagaimana menangani buzzer/bot/akun palsu?
- Berapa biaya per bulan kalau dipakai Pemkab?
- Kenapa Bupati mau pakai ini?
- Bagaimana kalau API platform ditutup?

---

## Bug
| # | Deskripsi | Prioritas | PIC | Status |
|---|---|---|---|---|
| | | | | |

## Keputusan (Decision Log)
| Tanggal | Keputusan | Alasan |
|---|---|---|
| | Sumber data: … | |
| | Provider LLM: … | |
