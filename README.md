# Tuntas Laporan

> Mendengar keluhan warga Jember dari media sosial, lalu mengubahnya menjadi tindakan

Tuntas Laporan mengumpulkan postingan publik dari **Threads, TikTok, Instagram, dan X**, lalu menggunakan AI untuk mengenali **keluhan warga**: apa masalahnya, di **kecamatan** mana, seberapa **mendesak**, dan **dinas (OPD)** mana yang bertanggung jawab. Hasilnya disajikan dalam dashboard untuk Bupati dan OPD Kabupaten Jember.

## Fitur
- 📊 **Ringkasan Bupati**: top isu minggu ini + ringkasan AI dalam bahasa sederhana
- 🗺️ **Peta 31 kecamatan**: sebaran keluhan per kategori
- 📰 **Feed keluhan**: filter per kategori, platform, wilayah, urgensi
- 🧩 **Pengelompokan isu**: ratusan postingan serupa digabung menjadi satu isu
- 🚨 **Deteksi lonjakan**: notifikasi Telegram sebelum isu viral
- 🏛️ **Routing ke OPD + status tindak lanjut**
- 🔒 **Privasi**: identitas penulis dianonimkan, tanpa fitur pelacakan individu

## Dokumentasi
| File | Isi |
|---|---|
| [`PRD.md`](PRD.md) | Kebutuhan produk, persona, fitur, metrik, risiko |
| [`ARCHITECTURE.md`](ARCHITECTURE.md) | Arsitektur, stack, skema DB, API, struktur repo |
| [`AGENTS.md`](AGENTS.md) | Panduan untuk AI coding agent & kontributor |

## Quick Start
```bash
cp .env.example .env            # isi API key LLM, DB URL, token Telegram
docker compose up -d db

cd backend
uv sync
uv run alembic upgrade head
uv run python scripts/seed_db.py
uv run python -m app.pipeline.run
uv run uvicorn app.main:app --reload

cd ../frontend
pnpm install && pnpm dev        # http://localhost:3000
```

### `.env.example`
```
LLM_PROVIDER=
LLM_API_KEY=
LLM_MODEL_CLASSIFY=
LLM_MODEL_SUMMARY=
EMBEDDING_MODEL=
AUTHOR_HASH_SALT=ganti-dengan-string-acak
TELEGRAM_BOT_TOKEN=
TELEGRAM_CHAT_ID=
NEXT_PUBLIC_API_URL=http://localhost:8000
```

## Tim
| Nama | Peran |
|---|---|
| … | Data Engineer |
| … | AI & Backend |
| … | Frontend & Produk |

## Catatan Etika
Sistem ini hanya memproses konten **publik**, menganonimkan identitas penulis, dan dirancang untuk **perbaikan layanan publik, bukan pengawasan warga**. Lihat `PRD.md` §8.
