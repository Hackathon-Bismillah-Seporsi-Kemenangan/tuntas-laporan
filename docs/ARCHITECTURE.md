# ARCHITECTURE — SuaraJember

## 1. Gambaran Umum

```
┌────────────────────┐   ┌──────────────┐   ┌────────────────────────────┐
│ Crawler Adapters   │   │ Import CSV/  │   │  Scheduler (APScheduler/   │
│ threads/tiktok/    │   │ JSONL manual │   │  cron, tiap 30–60 menit)   │
│ instagram/x        │   └──────┬───────┘   └─────────────┬──────────────┘
└─────────┬──────────┘          │                         │
          └──────────────┬──────┴─────────────────────────┘
                         ▼
                ┌─────────────────┐
                │  raw_posts (PG) │   data mentah, retensi 90 hari
                └────────┬────────┘
                         ▼
   ┌───────────────────────────────────────────────────────┐
   │ Pipeline (Python)                                     │
   │ 1. normalize   → bersihkan teks, slang, emoji         │
   │ 2. dedupe      → id + kemiripan teks (MinHash/simhash)│
   │ 3. prefilter   → keyword relevansi Jember (murah)     │
   │ 4. pii_mask    → hash username, mask HP/NIK/nama      │
   │ 5. classify    → LLM, output JSON terstruktur (batch) │
   │ 6. geocode     → gazetteer kecamatan/desa/landmark    │
   │ 7. embed       → vektor untuk clustering              │
   │ 8. cluster     → gabungkan jadi "isu"                 │
   │ 9. spike       → deteksi lonjakan per kategori×kec.   │
   └──────────────────────────┬────────────────────────────┘
                              ▼
                 ┌──────────────────────────┐
                 │ PostgreSQL + pgvector    │
                 │ posts, issues, alerts... │
                 └─────┬──────────────┬─────┘
                       ▼              ▼
              ┌──────────────┐  ┌──────────────────┐
              │ FastAPI REST │  │ Notifier         │
              └──────┬───────┘  │ (Telegram bot)   │
                     ▼          └──────────────────┘
              ┌──────────────────────────┐
              │ Next.js Dashboard        │
              │ Ringkasan · Peta · Feed  │
              │ Detail Isu · Per-OPD     │
              └──────────────────────────┘
```

## 2. Tech Stack

| Lapisan | Pilihan | Alasan |
|---|---|---|
| Crawler & pipeline | Python 3.11, `httpx`, `playwright` (jika perlu), `pydantic` | Ekosistem scraping + NLP terlengkap |
| LLM | Provider-agnostic lewat satu modul `llm.py` (model kecil/cepat untuk klasifikasi, model lebih besar untuk ringkasan) | Mudah ganti provider sesuai kredit |
| Embedding | Model embedding multibahasa (API atau `sentence-transformers`) | Clustering isu |
| Database | PostgreSQL 15 + `pgvector` (Supabase gratis atau Docker lokal) | Satu DB untuk relasional dan vektor |
| API | FastAPI | Cepat, auto-docs `/docs` |
| Frontend | Next.js (App Router) + TypeScript + Tailwind + shadcn/ui | Tampilan profesional dengan cepat |
| Grafik | Recharts | Sederhana |
| Peta | Leaflet / react-leaflet + GeoJSON batas kecamatan Jember | Gratis, tanpa API key |
| Notifikasi | Telegram Bot API | Paling mudah untuk demo (WhatsApp butuh approval) |
| Deploy | Frontend: Vercel · Backend: Railway/Render/VPS · DB: Supabase | Gratis/murah |

## 3. Strategi Sumber Data

**Keputusan diambil di Hari 1**, setelah tes cepat (maks. 2 jam per platform).

| Platform | Opsi akses (urut preferensi) | Catatan |
|---|---|---|
| Threads | API resmi Meta (jika fitur pencarian keyword tersedia untuk app kalian) → penyedia data pihak ketiga → impor manual | Cek dokumentasi terbaru |
| Instagram | Hashtag/akun lokal via API resmi (terbatas) → penyedia data → impor manual | Fokus ke **akun info lokal** dan komentarnya |
| TikTok | Research API (biasanya untuk akademisi) → penyedia data → impor manual | Ambil caption + komentar, bukan video |
| X/Twitter | API berbayar → penyedia data → impor manual | Mahal, prioritas terakhir |

Penyedia data pihak ketiga (mis. marketplace actor scraping) bisa mempercepat, tapi **baca ToS dan aturan lomba**.

**Prinsip:** semua adapter mengeluarkan `RawPost` yang sama, jadi sumber data bisa diganti tanpa mengubah pipeline.

**Wajib:** di Hari 1–2 kumpulkan **dataset cadangan** (≥ 2.000 postingan) dalam `data/seed/*.jsonl`. Demo tidak boleh bergantung pada crawler live.

Sumber dengan sinyal tinggi untuk Jember:
- Komentar di akun info lokal (contoh pola: `infojember`, `jemberterkini`, dan sejenisnya; **verifikasi nama akun aktual**).
- Komentar di akun resmi Pemkab/Bupati, tempat warga sering menulis keluhan langsung.
- Hashtag: `#jember`, `#infojember`, `#jemberviral`, `#jalanrusakjember`.

## 4. Skema Data

Kanal web Laravel menerima aduan langsung di `/aduan`. Migrasi `2026_12_13_000000_create_citizen_reports.php` membuat `citizen_reports` (hash kode privat unik, kecamatan, patokan dan uraian tersamarkan, path foto privat opsional, kategori, OPD, relasi isu opsional, status) dan `citizen_report_updates` (riwayat status dan pesan untuk warga). Status aduan dikelola petugas di `/tinjauan/aduan` secara independen dari status isu. Pelacakan menggunakan POST dengan kode, tanpa akun warga. Foto JPEG/PNG diproses dengan ekstensi PHP GD, disimpan ulang sebagai JPEG tanpa metadata, dan hanya dapat dibuka petugas. Pengiriman dan tinjauan berjalan tanpa crawler atau LLM.

```sql
-- Referensi wilayah
CREATE TABLE kecamatan (
  id SERIAL PRIMARY KEY,
  nama TEXT UNIQUE NOT NULL,
  geojson JSONB
);

CREATE TABLE desa (
  id SERIAL PRIMARY KEY,
  kecamatan_id INT REFERENCES kecamatan(id),
  nama TEXT NOT NULL,
  tipe TEXT CHECK (tipe IN ('desa','kelurahan'))
);

CREATE TABLE landmark (           -- "alun-alun", "pasar tanjung", "jl. gajah mada"
  id SERIAL PRIMARY KEY,
  nama TEXT NOT NULL,
  alias TEXT[],
  kecamatan_id INT REFERENCES kecamatan(id)
);

CREATE TABLE opd (
  id SERIAL PRIMARY KEY,
  kode TEXT UNIQUE NOT NULL,      -- 'DPU_BMSDA', 'DLH', ...
  nama TEXT NOT NULL
);

-- Data mentah (retensi 90 hari)
CREATE TABLE raw_posts (
  id BIGSERIAL PRIMARY KEY,
  platform TEXT NOT NULL,          -- threads|tiktok|instagram|x|import
  platform_post_id TEXT NOT NULL,
  parent_post_id TEXT,             -- jika ini komentar
  author_handle TEXT,              -- disimpan mentah HANYA di sini
  text TEXT,
  url TEXT,
  posted_at TIMESTAMPTZ,
  likes INT, comments INT, shares INT, views INT,
  media_type TEXT,
  raw JSONB,
  crawled_at TIMESTAMPTZ DEFAULT now(),
  processed BOOLEAN DEFAULT false,
  UNIQUE (platform, platform_post_id)
);

-- Data olahan (aman untuk dashboard)
CREATE TABLE posts (
  id BIGSERIAL PRIMARY KEY,
  raw_post_id BIGINT REFERENCES raw_posts(id) ON DELETE SET NULL,
  platform TEXT NOT NULL,
  author_hash TEXT,                -- sha256(handle + salt)
  text_masked TEXT NOT NULL,
  url TEXT,
  posted_at TIMESTAMPTZ,
  engagement INT,
  is_relevant BOOLEAN,
  is_complaint BOOLEAN,
  category TEXT,
  subcategory TEXT,
  sentiment TEXT CHECK (sentiment IN ('negatif','netral','positif')),
  urgency SMALLINT CHECK (urgency BETWEEN 1 AND 5),
  location_text TEXT,
  kecamatan_id INT REFERENCES kecamatan(id),
  desa_id INT REFERENCES desa(id),
  opd_id INT REFERENCES opd(id),
  summary TEXT,
  confidence REAL,
  embedding VECTOR(768),           -- sesuaikan dimensi model
  issue_id BIGINT,
  human_corrected BOOLEAN DEFAULT false,
  created_at TIMESTAMPTZ DEFAULT now()
);

CREATE TABLE issues (
  id BIGSERIAL PRIMARY KEY,
  title TEXT NOT NULL,
  summary TEXT,
  category TEXT,
  kecamatan_id INT REFERENCES kecamatan(id),
  opd_id INT REFERENCES opd(id),
  post_count INT DEFAULT 0,
  total_engagement INT DEFAULT 0,
  max_urgency SMALLINT,
  priority_score REAL,
  status TEXT DEFAULT 'baru' CHECK (status IN ('baru','diteruskan','ditangani','selesai')),
  first_seen TIMESTAMPTZ,
  last_seen TIMESTAMPTZ,
  centroid VECTOR(768)
);

CREATE TABLE issue_status_log (
  id BIGSERIAL PRIMARY KEY,
  issue_id BIGINT REFERENCES issues(id),
  from_status TEXT, to_status TEXT,
  note TEXT,
  changed_by TEXT,
  changed_at TIMESTAMPTZ DEFAULT now()
);

CREATE TABLE alerts (
  id BIGSERIAL PRIMARY KEY,
  type TEXT,                       -- 'spike' | 'urgent' | 'weekly_summary'
  category TEXT,
  kecamatan_id INT,
  issue_id BIGINT,
  message TEXT,
  z_score REAL,
  sent_at TIMESTAMPTZ,
  created_at TIMESTAMPTZ DEFAULT now()
);

CREATE TABLE audit_log (           -- siapa membuka detail apa
  id BIGSERIAL PRIMARY KEY,
  actor TEXT, action TEXT, target TEXT,
  at TIMESTAMPTZ DEFAULT now()
);
```

**Implementasi Laravel saat ini:** migrasi di `database/migrations/` adalah sumber skema yang berjalan. `raw_posts.processed` menandai teks yang sudah ditangani; `pipeline:classify` hanya memilih baris dengan nilai `false`. Crawler mempertahankan nilai ini saat teks tidak berubah dan mengembalikannya ke `false` saat teks sumber diedit. `posts` menyimpan hanya kandidat keluhan, dengan `title`, `summary` bahasa Indonesia yang sudah disamarkan, dan `text_masked`. Kolom `summary` ditambahkan melalui migrasi `2026_12_11_031935_add_summary_to_posts_table.php`; baris lama dapat tetap `null` hingga diklasifikasi ulang. `classification_cache` menyimpan hasil AI berdasarkan hash dari prompt, skema output, teks yang sudah disamarkan, konteks komentar, dan tag lokasi. Baris baru dengan isi yang sama dapat memakai hasil tersebut tanpa memanggil AI lagi. Hasil re-klasifikasi memperbarui laporan lama; jika teks baru bukan keluhan, laporan lama dihapus.

Migrasi `2026_12_11_060714_add_review_gate_to_posts_table.php` menambah `posts.review_status` (`pending`, `approved`, `rejected`; default `pending`), `reviewed_by` (FK `users`, nullable), `reviewed_at`, dan `review_note`. Migrasi menandai seluruh laporan yang sudah ada sebagai `approved` agar data demo tetap tampil. Kandidat bukan video yang baru atau diklasifikasi ulang kembali `pending`; pengguna login memprosesnya lewat `GET /tinjauan` dan `PATCH /tinjauan/{post}`. Alasan wajib untuk penolakan; koreksi dan catatan disamarkan sebelum disimpan. Kandidat video diputuskan oleh `VideoDecision` setelah klasifikasi: hanya keluhan yang lolos ambang perhatian, urgensi minimal 4, dan confidence minimal 0,75 yang menjadi `approved`; sisanya `rejected` dengan alasan. Keputusan otomatis menyimpan `reviewed_by = null`, `reviewed_at`, dan `review_note`. `pipeline:decide-videos` memproses kandidat video lama yang masih `pending`. Hanya `approved` dipakai oleh Ringkasan, Laporan, Peta, Isu, pengelompokan isu, detail sumber, dan perubahan status tindak lanjut. Aturan ini tidak mengubah skema DB.

Sebelum memanggil LLM, `VideoTrend` memeriksa jumlah tayangan, suka, komentar, atau berbagi video terhadap ambang per platform di `config/jember.php`. Crawler tetap menyimpan video mentah agar kenaikan metrik pada crawl berikutnya dapat dikenali, tetapi hanya mengambil komentar untuk video yang lolos. Video dan komentar video yang belum lolos tetap `raw_posts.processed = false`; laporan yang sudah disetujui sebelumnya tidak dihapus secara retroaktif. Ini aturan perhatian publik berbasis metrik, bukan label tren resmi dari platform. `withExists` pada relasi `rawPost` menaruh video yang lolos di atas daftar laporan. Tidak ada perubahan skema untuk tahap ini.

## 5. Kontrak Klasifikasi LLM

Input berupa batch 10–20 postingan (teks sudah di-mask). Output berupa array JSON:

```json
{
  "id": 123,
  "is_relevant": true,
  "is_complaint": true,
  "category": "infrastruktur_jalan",
  "subcategory": "jalan_berlubang",
  "sentiment": "negatif",
  "urgency": 4,
  "location_text": "jalan depan pasar Ambulu",
  "kecamatan": "Ambulu",
  "desa": null,
  "opd": "DPU_BMSDA",
  "summary": "Warga mengeluhkan jalan berlubang di depan Pasar Ambulu yang membahayakan pengendara.",
  "confidence": 0.86
}
```

Aturan:
- Kategori dan OPD **wajib** dari daftar di `TAXONOMY.md`. Validasi dengan Pydantic, dan nilai di luar daftar diubah menjadi `lainnya`.
- `kecamatan` divalidasi ulang oleh gazetteer, karena LLM bisa berhalusinasi.
- Prompt berisi **few-shot examples** lokal (campuran Indonesia–Jawa–Madura), termasuk contoh sarkasme.
- Temperature 0, dan simpan versi prompt (`prompt_version`) agar evaluasi bisa diulang.

### Skala urgensi
| Skor | Arti | Contoh |
|---|---|---|
| 5 | Mengancam nyawa / darurat | Banjir masuk rumah, jembatan putus, wabah |
| 4 | Gangguan berat layanan dasar | Air PDAM mati berhari-hari, jalan utama rusak parah |
| 3 | Gangguan sedang | Lampu jalan mati, sampah menumpuk |
| 2 | Ketidaknyamanan | Antrean lama di Dispendukcapil |
| 1 | Saran / aspirasi umum | "Semoga taman kota diperbanyak" |

## 6. Algoritma Kunci

**Clustering isu (online, sederhana):**
1. Untuk posting baru yang `is_complaint = true`, cari isu dengan kategori dan kecamatan sama dalam 14 hari terakhir.
2. Jika cosine similarity dengan centroid ≥ 0.80, gabungkan ke isu tersebut lalu update centroid dan hitungan.
3. Jika tidak, buat isu baru. Judul dan ringkasan dibuat oleh LLM setelah isu berisi ≥ 3 posting.

**Priority score:**
```
priority = log1p(post_count) * 1.0
         + log1p(total_engagement) * 0.5
         + max_urgency * 0.8
         + recency_boost (1.0 jika last_seen < 24 jam)
```

**Deteksi lonjakan:**
- Hitung volume harian per (kategori × kecamatan).
- `z = (hari_ini - mean_7hari) / (std_7hari + 1)`
- Alert jika `z ≥ 2.5` **dan** `hari_ini ≥ 5` posting. Debounce 1 alert per kombinasi per 24 jam.

## 7. API Endpoint (FastAPI)

| Method | Path | Fungsi |
|---|---|---|
| GET | `/api/summary?range=7d` | KPI, top isu, ringkasan AI |
| GET | `/api/trends?range=30d&category=` | Time series |
| GET | `/api/map?range=7d&category=` | Agregat per kecamatan |
| GET | `/api/posts?category=&kecamatan=&platform=&urgency_min=&page=` | Feed keluhan |
| GET | `/api/issues?status=&opd=&sort=priority` | Daftar isu |
| GET | `/api/issues/{id}` | Detail isu + contoh posting |
| PATCH | `/api/issues/{id}/status` | Update status tindak lanjut |
| PATCH | `/api/posts/{id}` | Koreksi manual klasifikasi |
| GET | `/api/report/weekly` | Laporan mingguan (markdown/PDF) |
| POST | `/api/admin/run-pipeline` | Picu pipeline manual (untuk demo) |

## 8. Struktur Repo

```
suarajember/
├── AGENTS.md  PRD.md  ARCHITECTURE.md  TAXONOMY.md  TASKS.md  README.md
├── backend/
│   ├── app/
│   │   ├── main.py              # FastAPI
│   │   ├── api/                 # routers
│   │   ├── db/                  # models, session, migrations (alembic)
│   │   ├── crawlers/
│   │   │   ├── base.py          # interface CrawlerAdapter -> list[RawPost]
│   │   │   ├── threads.py  tiktok.py  instagram.py  x.py
│   │   │   └── importer.py      # CSV/JSONL
│   │   ├── pipeline/
│   │   │   ├── normalize.py  dedupe.py  prefilter.py  pii.py
│   │   │   ├── classify.py  geocode.py  embed.py  cluster.py  spike.py
│   │   │   └── run.py           # orkestrasi
│   │   ├── llm/
│   │   │   ├── client.py        # wrapper provider
│   │   │   └── prompts/         # classify_v1.md, summary_v1.md
│   │   ├── notify/telegram.py
│   │   └── taxonomy.py          # load dari data/taxonomy/*.json
│   ├── data/
│   │   ├── seed/                # dataset cadangan
│   │   ├── taxonomy/            # categories.json, opd.json, kecamatan.json, landmarks.json, slang.json
│   │   ├── geo/jember_kecamatan.geojson
│   │   └── eval/labeled_200.jsonl
│   ├── scripts/                 # seed_db.py, eval_classifier.py
│   └── tests/
├── frontend/
│   ├── app/
│   │   ├── page.tsx             # Ringkasan (Bupati)
│   │   ├── peta/page.tsx
│   │   ├── keluhan/page.tsx
│   │   ├── isu/[id]/page.tsx
│   │   └── opd/[kode]/page.tsx
│   ├── components/
│   └── lib/api.ts
└── docker-compose.yml           # postgres+pgvector, backend
```
