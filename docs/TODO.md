# TODO

Stack: **Laravel only** (Blade + Tailwind for UI, queue jobs + scheduler for pipeline, PostgreSQL).
Tasks grouped by area. `D1`–`D7` = target day.

## Overview: Which Feature Needs What

| Feature | Crawler / Scraping | Reference Data | AI / LLM | Database | Page (Blade) |
|---|:-:|:-:|:-:|:-:|:-:|
| Collect posts (IG, TikTok, Threads) | ✅ | | | ✅ | |
| Import JSONL / seed data | | | | ✅ | |
| Text cleanup + PII mask | | ✅ slang | | ✅ | |
| Complaint classification | | ✅ categories/OPD | ✅ | ✅ | |
| Location (kecamatan/desa) | | ✅ gazetteer | | ✅ | |
| Issue clustering | | | ✅ embedding | ✅ | |
| Spike detection + Telegram | | | | ✅ | |
| Ringkasan (Bupati) + AI summary | | | ✅ | ✅ | ✅ |
| Peta kecamatan | | ✅ GeoJSON | | ✅ | ✅ |
| Feed Keluhan | | | | ✅ | ✅ |
| Detail Isu | | | | ✅ | ✅ |
| Per-OPD view | | | | ✅ | ✅ |
| Status follow-up | | | | ✅ | ✅ |
| Weekly report | | | ✅ | ✅ | ✅ |

Only **Collect posts** needs the crawler. Everything else runs on seed data, so the demo still works if crawling fails.

## Laravel Building Blocks

| Need | Use |
|---|---|
| Call Apify, LLM, Telegram | `Http` client (`timeout()`, `retry()`) |
| Pipeline steps | Queue jobs (`QUEUE_CONNECTION=database`) |
| Run every 30–60 min | Scheduler in `routes/console.php` |
| Manual run / import | Artisan commands (`php artisan pipeline:run`, `posts:import`) |
| Validate LLM output | `Validator` + fallback to `lainnya` / `null` |
| Vectors | Embedding in JSON column, cosine similarity in PHP (only compare issues with same category + kecamatan, last 14 days) |
| Pages | Blade + Tailwind (already installed via Vite) |
| Charts / map | Chart.js + Leaflet via npm |
| Filters | GET query string, `paginate()` |
| Admin actions | Laravel auth (login) or admin token middleware |
| Tests | Pest |

---

## 0. Prerequisites

### Accounts & Keys
- [ ] Apify account + API token (crawl Instagram, TikTok, Threads)
- [x] LLM: local LM Studio `qwen/qwen3.5-9b` (no key)
- [ ] Telegram bot token + chat ID (via @BotFather)
- [x] PostgreSQL (local or Supabase)
- [ ] Hosting that runs Laravel + queue worker + scheduler (Laravel Cloud / Railway / VPS)
- [ ] Google Places API key (optional, reviews of public services)

### Decisions (D1)
- [x] Stack: Laravel
- [x] LLM provider: local LM Studio (OpenAI-compatible, swap via `.env`)
- [ ] Final product name
- [ ] Contest rules on scraping / third-party data

## 1. Crawler & Scraping
- [ ] D1 List active local Jember info accounts (IG, TikTok, Threads), verify real names
- [ ] D1 Keyword + hashtag list (place names, kecamatan, landmarks, `#jember`, `#infojember`, ...)
- [ ] D1 Test Apify actors: IG comments, TikTok search/comments, Threads (max 1 hour each), note cost and data quality
- [ ] D1 First pull ≥ 300 real posts → `database/seed/*.jsonl`
- [x] D2 Apify service class → map result to `raw_posts` row
- [ ] D2 Seed ≥ 1,500 posts (target ≥ 2,000 total)
- [ ] D3 Artisan command `crawl:apify` + schedule it
- [ ] D4 Schedule pipeline every 30–60 minutes

## 2. Data Import & Seed (no crawler)
- [ ] D2 Artisan command `posts:import {file}` (JSONL → `raw_posts`, skip duplicates)
- [ ] D4 Spike scenario batch for demo (inject to trigger alert)

## 3. Reference Data
- [ ] D1 Kecamatan + desa list
- [ ] D1 GeoJSON boundaries of 31 kecamatan → `public/geo/`
- [ ] D2 Categories + subcategories + OPD codes in one JSON file
- [ ] D2 Landmarks JSON (≥ 50 entries)
- [ ] D2 Jawa/Madura slang JSON (≥ 80 entries)
- [ ] D2 Label 200 posts for evaluation

## 4. Database
- [x] D1 PostgreSQL database `tuntas_laporan`
- [ ] D1 Migrations + models: kecamatan, desa, landmark, opd, raw_posts, posts, issues, issue_status_log, alerts, audit_log
- [ ] D1 Seeders: kecamatan, desa, OPD, categories

## 5. AI Pipeline (queue jobs)
- [x] D1 LLM service class + 1 test classification call
- [ ] D2 Normalize, dedupe, prefilter
- [x] D2 PII mask (username hash with salt, phone, NIK) + Pest test. Names not masked yet
- [x] D2 Classification prompt v1 + batching + validation (`pipeline:classify`)
- [ ] D2 Cache LLM result by text hash
- [ ] D2 Geocode (kecamatan, desa, landmark, exact + fuzzy)
- [ ] D3 Artisan command `classifier:eval` (precision/recall per field) → prompt v2
- [ ] D3 Run full pipeline on seed, collect wrong cases, fix prompt
- [x] D3 Cluster into issues by category + kecamatan (`pipeline:cluster`)
- [ ] Embedding-based clustering + LLM issue title/summary
- [ ] D4 Spike detection + alerts table
- [ ] D4 Weekly AI summary

## 6. Pages & Routes (Blade)
- [ ] D1 Base layout + sidebar (Ringkasan, Peta, Keluhan, Isu, OPD)
- [ ] D1 Render Jember kecamatan GeoJSON in Leaflet
- [x] D3 Ringkasan page: KPI, top 5 issues, summary, 7/30-day volume chart (summary is a template from the numbers, not LLM yet)
- [x] D3 Peta page: markers per kecamatan + filters + report popup (no kecamatan boundaries yet, so no choropleth)
- [ ] D3 Feed Keluhan page: filter category, platform, kecamatan, urgency, date
- [x] D4 Isu page: list + detail, example report, status, follow-up notes
- [ ] D4 Per-OPD page
- [x] D4 Update issue status (history kept in `issue_notes`)
- [ ] D4 Correct post classification (admin only)
- [ ] D4 Weekly report page
- [ ] D4 Manual "run pipeline" button (admin only)
- [ ] D5 Empty / error states, consistent category colors, tablet responsive

## 7. Notifications
- [ ] D4 Telegram notifier (spike alert + weekly summary)

## 8. Deploy & QA
- [ ] D1 `.env.example` with real keys (Apify, LLM, Telegram, `AUTHOR_HASH_SALT`)
- [ ] D5 Deploy app + DB, run queue worker + scheduler on server
- [ ] D5 End-to-end test, log bugs
- [ ] D5 Privacy check: no username, phone number, or raw post URL in pages
- [ ] D6 Fix critical bugs only
- [ ] D7 Last critical fixes

## 9. Pitch & Submit
- [ ] D4 Pitch deck outline
- [ ] D6 Final accuracy table + cost per 1,000 posts
- [ ] D6 Dataset stats + 3 real issues found
- [ ] D6 Final pitch deck + backup demo video
- [ ] D6 Rehearse demo ×2
- [ ] D7 Final README + demo link + video
- [ ] D7 Q&A practice
- [ ] D7 Submit ≥ 3 hours before deadline
