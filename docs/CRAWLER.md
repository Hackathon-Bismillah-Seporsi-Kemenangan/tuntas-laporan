# Crawler

## Setup
1. Get an Apify token: https://console.apify.com/settings/integrations
2. Put it in `.env`: `APIFY_TOKEN=apify_api_...` (never commit it)
3. `php artisan migrate`

## TikTok

```bash
php artisan crawl:tiktok                                    # default complaint queries
php artisan crawl:tiktok --q="@wadulguse" --q="pdam jember" --days=30 --comments=30
```

| Option | Meaning | Default |
|---|---|---|
| `--q` | `@profile`, `#hashtag`, or plain search text. Repeatable. | `jalan rusak jember`, `banjir jember`, `pdam jember`, `keluhan warga jember` |
| `--limit` | Videos per query / hashtag / profile | 50 |
| `--comments` | Comments per video, `0` to skip | 20 |
| `--days` | Only keep videos from the last N days, `0` for all | 0 |

Flow: Apify `clockworks/tiktok-scraper` (videos) → store raw video metrics → fetch comments only for videos with enough public attention → `raw_posts`.

Useful sources found so far: `@wadulguse` (Bupati complaint channel), `@pemkabjember`, `@jembernow`, `@heyjember` (local news with citizen complaints). Plain `#jember` is mostly entertainment.

Keep runs small for now (`--limit=10`, few queries): one Apify call waits max 300 seconds, so a big run can time out and still be billed.

## Instagram

```bash
php artisan crawl:instagram                                           # default accounts + #infojember
php artisan crawl:instagram --q="@infojember" --q="#banjirjember" --days=7 --comments=30
```

Same options as TikTok, but `--q` only takes `@profile` or `#hashtag`: Instagram has no keyword search for posts, so plain text is skipped with a warning.

Flow: `#hashtag` → Apify `apify/instagram-hashtag-scraper`, `@profile` → Apify `apify/instagram-scraper` (also filters `--days` on Apify's side) → comments via `apify/instagram-comment-scraper`, only for posts that have comments → `raw_posts`.

- `platform_post_id` is the post **shortCode** (the id in the URL, e.g. `DgZNLd3Sr1x`); comments link to it via `parent_post_id`.
- `media_type` is `image`, `video`, `sidecar` (carousel) or `comment`.
- `likes` is empty when the owner hides the like count.

Useful sources found so far: `@infojember`, `@jember.keras` (local news, incidents + complaint comments), `@pemkabjember` (mostly praise, sometimes complaints in comments). `#jember` is mostly entertainment, `#jalanrusakjember` returned nothing recent.

## Threads

```bash
php artisan crawl:threads                                    # default: @infojember + keyword "jember"
php artisan crawl:threads --q="@infojember" --q="banjir" --days=7 --comments=10
```

Same options as TikTok. `--q` takes a keyword, `#hashtag` (treated as keyword) or `@profile`. `--limit` and `--comments` are raised to at least 10 (actor minimum).

Flow: keywords → Apify `futurizerush/meta-threads-scraper` (mode `search`, newest first, `--days` filtered on Apify's side), `@profile` → same actor (mode `user`) → replies via `futurizerush/threads-replies-scraper` (max 20 posts per run, only posts that have replies) → `raw_posts`.

- `platform_post_id` is the post code (the id in the URL); replies link to their post via `parent_post_id`.
- `media_type` is `text`, `photo`, `video`, `carousel` or `comment`.
- Search without login **only works with single words**: `jember` returns posts, `banjir jember` or `pdam jember` return nothing.
- Only `@infojember` exists on Threads; `@jember.keras` and `@pemkabjember` do not.
- Cost: $2.50 per 1,000 results + about $0.05 per run.

Relevance is low: keyword `jember` is mostly chatter, job offers and selling. First real run: 30 posts + 109 replies → 6 reports (TikTok 40%, Instagram 15%, Threads 4%).

## "Perbarui" Button

Every dashboard page has **Perbarui**. It queues job `App\Jobs\RefreshData`:
1. `crawl:tiktok`, `crawl:instagram`, `crawl:threads` in parallel (each `--limit=10 --comments=10 --days=7`)
2. `pipeline:classify` (which also runs `pipeline:cluster`)
3. `pipeline:decide-videos` (re-checks rejected/pending videos whose attention went viral)

A dialog shows the current step and reloads the page when done.

- **Needs a queue worker** with a long timeout: `composer run dev` (already set), or `php artisan queue:work --timeout=3700`. Without a worker the dialog stays on "Menunggu antrean" and tells you to start one.
- Limited to `refresh_daily_limit` runs per day (`3` in `config/jember.php`), counted when a run starts. A second click while it runs does not start another run, and the user can stop an active run after the current step finishes.
- If one platform fails, the others still run; the dialog lists what failed.

## Video Attention Gate

Videos from TikTok, Instagram, Threads, and imported X data must meet **at least one** engagement threshold before their text or comments reach the LLM. This is a local heuristic for "widely discussed," not an official trending label from a platform. The values live in `config/jember.php` under `video_trending`:

| Platform | Views | Likes | Comments | Shares/reposts |
|---|---:|---:|---:|---:|
| TikTok | 10,000 | 500 | 25 | 30 |
| Instagram | 10,000 | 500 | 25 | 30 |
| Threads | 3,000 | 100 | 10 | 10 |
| X (imported data) | 3,000 | 100 | 10 | 10 |

All fetched video captions and metrics remain in private `raw_posts`; a quiet video stays `processed = false` and is checked again after later crawls update its metrics. The crawler does not spend an extra comment/reply request on quiet videos. Comments already stored under a quiet video also wait. Missing engagement metrics do not count as evidence of popularity; a video with no qualifying metric waits. Non-video posts and their comments follow the existing path. The review history shows views, likes, comments, and shares for videos. Approved videos appear at the top of the Laporan list by default; urgency and newest sorting remain available. Existing approved reports are not retroactively removed.

**Automatic video decision:** after the LLM marks a qualifying video as a Jember complaint, `VideoDecision` approves it only when urgency is at least **4 (Tinggi)** and AI confidence is at least **0.75**. Both values are configured under `jember.video_auto_approval`. Videos below either threshold are rejected automatically with a stored reason and stay off the dashboard. Invalid or missing confidence does not qualify. The decision records `reviewed_at`, leaves `reviewed_by = null`, and appears as **Sistem** in review history. This is a rule based on scraped metrics and AI output, not independent verification of the event. Staff cannot manually approve or reject videos. To process videos that were already pending before this rule, run `php artisan pipeline:decide-videos` once.

## Classify Into Reports (local AI)

Crawled rows are raw text. `pipeline:classify` turns complaint candidates into `posts`: title, summary, category, urgency, kecamatan/desa, OPD. Video candidates receive the automatic decision above. New and reclassified **non-video** candidates enter the private **Tinjauan laporan** queue (`/tinjauan`) with `review_status = pending`. A logged-in user checks the masked source text, corrects fields if needed, and approves or rejects the candidate. Rejection requires a reason. Only approved reports appear in Ringkasan, Laporan, Peta, and Isu.

1. Start an OpenAI-compatible LLM server. Either:
   - **LM Studio** on this Mac: load `qwen/qwen3.5-9b`, start the server. `.env`: `LLM_BASE_URL=http://127.0.0.1:1234/v1`, `LLM_MODEL=qwen/qwen3.5-9b`
   - **Ollama** on another laptop in the same network (must listen on the network: `OLLAMA_HOST=0.0.0.0 ollama serve`). `.env`: `LLM_BASE_URL=http://<laptop-ip>:11434/v1`, `LLM_MODEL=qwen3.5:9b-q4_K_M`. Check with `curl http://<laptop-ip>:11434/api/tags`. The first call loads the model (about 2.5 minutes), then about 15 seconds per call.
   - **Fallback:** set `LLM_FALLBACK_BASE_URL` (+ `LLM_FALLBACK_MODEL`) to use a second server when the first is unreachable, times out or returns a server error. Example: primary Ollama on the other laptop, fallback LM Studio on this Mac (`http://127.0.0.1:1234/v1`, `qwen/qwen3.5-9b`). After the first failure the rest of the run stays on the fallback; `storage/logs/laravel.log` gets a warning. LM Studio must be able to load the model: unload other models first, or it refuses with "insufficient system resources".
2. `.env`: also a random `AUTHOR_HASH_SALT` (`openssl rand -hex 32`, never change it later).
3. Run after every crawl:

```bash
php artisan pipeline:classify              # all rows with processed = false
php artisan pipeline:classify --limit=20   # small test
```

- At the end it runs `php artisan pipeline:cluster`, which groups **approved** reports with the same category + kecamatan into an open issue (table `issues`, shown on the Isu page). Approval also triggers clustering. Reports without kecamatan or in `lainnya` are not grouped.
- Emoji and very short comments are skipped without calling the AI.
- Quiet videos and their comments are excluded from LLM calls until a later crawl shows enough attention. `--limit` counts candidates after this gate and the short-text check.
- Usernames, phone numbers and NIK are masked before the AI sees the text and before it is saved in `posts`.
- If LM Studio is down, the command stops and the rest stays `processed = false` for the next run.
- About 4 seconds per post on this Mac. 270 rows took about 15 minutes.
- Prompt: `resources/prompts/classify.md`. Edit it, then re-run on everything:
  `psql -d tuntas_laporan -c "delete from posts" -c "update raw_posts set processed = false"`

## Where the Data Is Saved

**Local PostgreSQL**: database `tuntas_laporan`, table `raw_posts`. No files are written.

```bash
psql -d tuntas_laporan -c "select media_type, count(*) from raw_posts group by 1"
psql -d tuntas_laporan -c "select media_type, author_handle, posted_at, left(text, 80) from raw_posts order by id desc limit 20"
```

GUI (TablePlus / DBeaver): `127.0.0.1:5432`, database `tuntas_laporan`.

| Column | Content |
|---|---|
| `platform` | `tiktok`, `instagram` or `threads` |
| `platform_post_id` | TikTok video ID, Instagram shortCode, Threads post code, or comment ID |
| `parent_post_id` | For a comment: ID of its video or post |
| `media_type` | `video`, `image`, `sidecar`, `text`, `photo`, `carousel`, or `comment` |
| `author_handle` | Username. Stored **only** in this table (privacy rule) |
| `text`, `url`, `posted_at` | Post content (`posted_at` in UTC) |
| `likes`, `comments`, `shares`, `views` | Engagement |
| `raw` | Full original JSON from Apify |
| `crawled_at` | When we fetched it |
| `processed` | `false` until the AI pipeline handles it |

Re-running is safe: the same post is not saved twice. Metrik diperbarui tanpa mengulang klasifikasi jika teks tetap sama; jika teks berubah, postingan ditandai untuk klasifikasi ulang. Hasil teks yang sama dengan klasifikasi sebelumnya dapat dipakai dari `classification_cache` tanpa panggilan AI baru.

### Remember
- **Data is only on the machine that ran the crawler.** `git push` shares code, not the database. To share data, export to `database/seed/*.jsonl` and commit that file.
- **Apify also keeps a copy** under Console → Storage → Datasets, but deletes it after a while. Our database is the real copy.
