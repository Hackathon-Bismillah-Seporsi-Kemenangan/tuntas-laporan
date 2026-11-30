# AGENTS.md

Panduan untuk AI coding agent (Claude Code, Cursor, Copilot, dll.) dan anggota tim yang bekerja di repo ini.

## Konteks Proyek

**Tuntas Laporan** adalah dashboard social listening untuk Pemkab Jember. Sistem ini mengumpulkan postingan publik dari Threads, TikTok, Instagram, dan X, lalu mengklasifikasikannya dengan LLM menjadi keluhan per kategori, kecamatan, dan OPD, dan menampilkannya untuk Bupati dan OPD.

Ini proyek **lomba berdurasi 7 hari** dengan 3 orang. Prioritaskan **demo yang berjalan end-to-end** di atas kesempurnaan.

Baca sebelum mengerjakan apa pun:
- `PRD.md`: apa yang dibangun dan prioritasnya (P0/P1/P2)
- `ARCHITECTURE.md`: stack, skema DB, kontrak API, struktur repo
- `TAXONOMY.md`: kategori, OPD, kecamatan, kamus lokal (sumber kebenaran)
- `TASKS.md`: siapa mengerjakan apa, hari ini

## Aturan Wajib (jangan dilanggar)

1. **Privasi first.**
   - `author_handle` mentah **hanya** boleh ada di tabel `raw_posts`. Tabel `posts` dan semua respons API memakai `author_hash`.
   - Jangan pernah membuat endpoint, fitur, atau query yang mencari/mengurutkan berdasarkan identitas penulis.
   - Teks yang dikirim ke LLM dan ditampilkan di UI harus melewati `pipeline/pii.py` terlebih dahulu.
2. **Taksonomi tertutup.** Kategori, subkategori, dan kode OPD hanya boleh dari `backend/data/taxonomy/*.json`. Jangan hardcode string kategori di kode, tapi import dari `app/taxonomy.py`.
3. **Output LLM selalu divalidasi** dengan Pydantic. Nilai tidak valid di-fallback (`lainnya`, `null`), **jangan crash pipeline**.
4. **Jangan commit secret.** API key hanya di `.env` (lihat `.env.example`). `.env` ada di `.gitignore`.
5. **Demo tidak boleh bergantung pada crawler live.** Setiap fitur harus bisa jalan dengan `data/seed/*.jsonl`.
6. **Jangan ubah skema DB tanpa migrasi Alembic** dan update `ARCHITECTURE.md` §4.
7. **Jangan ubah kontrak API** (`ARCHITECTURE.md` §7) tanpa memberi tahu pemilik frontend dan memperbarui `frontend/lib/api.ts` serta tipe-tipenya.

## Stack & Perintah

### Backend (`backend/`)
- Python 3.11, FastAPI, SQLAlchemy 2.x, Alembic, Pydantic v2, httpx, pgvector
- Package manager: `uv` (atau pip + venv jika tidak tersedia)

```bash
cd backend
uv sync                                   # install deps
docker compose up -d db                   # postgres + pgvector
uv run alembic upgrade head               # migrasi
uv run python scripts/seed_db.py          # isi taksonomi + wilayah + seed posts
uv run python -m app.pipeline.run --limit 200   # jalankan pipeline
uv run uvicorn app.main:app --reload      # API di :8000, docs di /docs
uv run pytest                             # test
uv run ruff check . && uv run ruff format .
uv run python scripts/eval_classifier.py  # evaluasi vs data/eval/labeled_200.jsonl
```

### Frontend (`frontend/`)
- Next.js (App Router), TypeScript strict, Tailwind, shadcn/ui, Recharts, react-leaflet

```bash
cd frontend
pnpm install
pnpm dev            # :3000, butuh NEXT_PUBLIC_API_URL
pnpm lint && pnpm typecheck
pnpm build
```

## Konvensi Kode

**Umum**
- Nama variabel/fungsi dalam **bahasa Inggris**, teks UI dan konten dalam **bahasa Indonesia**.
- Istilah domain tetap bahasa Indonesia: `kecamatan`, `desa`, `opd`, `keluhan` boleh jadi nama field.
- Fungsi kecil dan murni bila memungkinkan, terutama di `pipeline/`. Tiap tahap pipeline: `def run(items: list[X]) -> list[Y]`.

**Python**
- Type hints wajib. Model data pakai Pydantic.
- Logging pakai `logging` / `structlog`, bukan `print`.
- Panggilan jaringan (crawler, LLM) wajib punya timeout, retry dengan backoff, dan rate limit.
- Crawler adapter mengimplementasikan `CrawlerAdapter` di `crawlers/base.py`:
  ```python
  class CrawlerAdapter(Protocol):
      platform: str
      def fetch(self, keywords: list[str], since: datetime, limit: int) -> list[RawPost]: ...
  ```

**LLM**
- Semua panggilan lewat `app/llm/client.py`, jangan panggil SDK provider langsung dari modul lain.
- Prompt disimpan sebagai file di `app/llm/prompts/` dengan versi (`classify_v1.md`, `classify_v2.md`). Simpan `prompt_version` di hasil.
- Kirim dalam **batch** (10–20 posting), temperature 0, minta output JSON.
- Cache hasil berdasarkan hash teks agar re-run tidak bayar dua kali.
- Prefilter keyword **sebelum** LLM untuk menghemat biaya.

**Frontend**
- Semua fetch lewat `lib/api.ts` dengan tipe yang cocok dengan respons FastAPI.
- Komponen di `components/` dan halaman di `app/`. Gunakan komponen shadcn yang sudah ada sebelum membuat yang baru.
- Tampilkan state loading, empty, dan error di setiap halaman.
- Warna kategori konsisten di semua grafik/peta (definisikan sekali di `lib/categories.ts`).
- Responsif minimal untuk laptop 1366px dan tablet. Bupati mungkin membuka dari iPad.

## Testing

- Unit test untuk: `pii.py` (wajib, karena masking adalah janji privasi), `geocode.py`, `spike.py`, dan validasi output LLM.
- Jangan memanggil LLM/API eksternal di unit test, gunakan fixture/mock.
- Sebelum menandai tugas selesai: `ruff` + `pytest` (backend) atau `lint` + `typecheck` (frontend) harus lolos.

## Git

- Branch: `feat/<area>-<singkat>`, `fix/...`, mis. `feat/pipeline-classify`.
- Commit kecil, pesan imperatif bahasa Inggris: `add spike detection for kecamatan x category`.
- `main` harus selalu bisa di-demo-kan. Merge via PR dan minta minimal 1 anggota tim melihat.
- Mulai Hari 5: **feature freeze**, hanya bugfix dan polish.

## Hal yang Perlu Ditanyakan ke Manusia (jangan diputuskan sendiri)

- Menambah platform/sumber data baru atau metode crawling baru (implikasi ToS/hukum).
- Mengubah daftar kategori/OPD.
- Menambah dependency berat (>50MB) atau layanan berbayar.
- Apa pun yang menyentuh data identitas pengguna.
