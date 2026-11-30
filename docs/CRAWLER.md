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

Flow: Apify `clockworks/tiktok-scraper` (videos) → Apify `clockworks/tiktok-comments-scraper` (comments of those videos) → `raw_posts`.

Useful sources found so far: `@wadulguse` (Bupati complaint channel), `@pemkabjember`, `@jembernow`, `@heyjember` (local news with citizen complaints). Plain `#jember` is mostly entertainment.

Keep runs small for now (`--limit=10`, few queries): one Apify call waits max 300 seconds, so a big run can time out and still be billed.

## Where the Data Is Saved

**Local PostgreSQL**: database `tuntas_laporan`, table `raw_posts`. No files are written.

```bash
psql -d tuntas_laporan -c "select media_type, count(*) from raw_posts group by 1"
psql -d tuntas_laporan -c "select media_type, author_handle, posted_at, left(text, 80) from raw_posts order by id desc limit 20"
```

GUI (TablePlus / DBeaver): `127.0.0.1:5432`, database `tuntas_laporan`.

| Column | Content |
|---|---|
| `platform` | `tiktok` |
| `platform_post_id` | TikTok video ID or comment ID |
| `parent_post_id` | For a comment: ID of its video |
| `media_type` | `video` or `comment` |
| `author_handle` | Username. Stored **only** in this table (privacy rule) |
| `text`, `url`, `posted_at` | Post content (`posted_at` in UTC) |
| `likes`, `comments`, `shares`, `views` | Engagement |
| `raw` | Full original JSON from Apify |
| `crawled_at` | When we fetched it |
| `processed` | `false` until the AI pipeline handles it |

Re-running is safe: the same post is not saved twice, only its likes/views/raw are refreshed.

### Remember
- **Data is only on the machine that ran the crawler.** `git push` shares code, not the database. To share data, export to `database/seed/*.jsonl` and commit that file.
- **Apify also keeps a copy** under Console → Storage → Datasets, but deletes it after a while. Our database is the real copy.
