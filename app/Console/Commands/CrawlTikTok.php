<?php

namespace App\Console\Commands;

use App\Models\RawPost;
use App\Services\Apify;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

#[Signature('crawl:tiktok
    {--q=* : Search query, #hashtag, or @profile (repeatable)}
    {--limit=50 : Videos per query, hashtag, or profile}
    {--comments=20 : Comments per video, 0 to skip}
    {--days=0 : Only keep videos posted in the last N days, 0 for all}')]
#[Description('Crawl TikTok videos and their comments via Apify into raw_posts')]
class CrawlTikTok extends Command
{
    // Complaint phrases return far more relevant posts than plain #jember, which is mostly entertainment.
    private const DEFAULT_QUERIES = ['jalan rusak jember', 'banjir jember', 'pdam jember', 'keluhan warga jember'];

    /**
     * Execute the console command.
     */
    public function handle(Apify $apify): int
    {
        if (! config('services.apify.token')) {
            $this->error('APIFY_TOKEN is not set in .env');

            return self::FAILURE;
        }

        $queries = collect($this->option('q') ?: self::DEFAULT_QUERIES)->filter()->groupBy(fn (string $query) => match ($query[0]) {
            '#' => 'hashtags',
            '@' => 'profiles',
            default => 'searchQueries',
        });
        $days = (int) $this->option('days');
        $since = $days > 0 ? now()->subDays($days) : null;

        $this->info('Fetching videos...');
        $videos = $this->rows($apify->run('clockworks/tiktok-scraper', [
            'hashtags' => $queries->get('hashtags', collect())->map(fn (string $tag) => ltrim($tag, '#'))->all(),
            'profiles' => $queries->get('profiles', collect())->map(fn (string $handle) => ltrim($handle, '@'))->all(),
            'searchQueries' => $queries->get('searchQueries', collect())->all(),
            'resultsPerPage' => (int) $this->option('limit'),
            'shouldDownloadVideos' => false,
            'shouldDownloadCovers' => false,
            'shouldDownloadSubtitles' => false,
        ]), 'id', fn (array $item) => [
            'parent_post_id' => null,
            'author_handle' => $item['authorMeta']['name'] ?? null,
            'url' => $item['webVideoUrl'] ?? null,
            'likes' => $item['diggCount'] ?? null,
            'comments' => $item['commentCount'] ?? null,
            'shares' => $item['shareCount'] ?? null,
            'views' => $item['playCount'] ?? null,
            'media_type' => 'video',
        ]);

        if ($since) {
            // Filtered before fetching comments so we don't pay for comments on old videos.
            [$videos, $old] = $videos->partition(fn (array $row) => $row['posted_at']?->gte($since));
            $videos = $videos->values();
            $this->info("Skipped {$old->count()} videos older than {$days} days.");
        }

        $this->store($videos);

        $comments = collect();
        $videoUrls = $videos->pluck('url')->filter()->values();

        if ((int) $this->option('comments') > 0 && $videoUrls->isNotEmpty()) {
            $this->info("Fetching comments for {$videoUrls->count()} videos...");
            $comments = $this->rows($apify->run('clockworks/tiktok-comments-scraper', [
                'postURLs' => $videoUrls->all(),
                'commentsPerPost' => (int) $this->option('comments'),
                'maxRepliesPerComment' => 0,
            ]), 'cid', fn (array $item) => [
                'parent_post_id' => $item['awemeId'] ?? (Str::match('~/video/(\d+)~', $item['videoWebUrl'] ?? '') ?: null),
                'author_handle' => $item['uniqueId'] ?? null,
                'url' => $item['videoWebUrl'] ?? null,
                'likes' => $item['diggCount'] ?? null,
                'comments' => $item['replyCommentTotal'] ?? null,
                'shares' => null,
                'views' => null,
                'media_type' => 'comment',
            ]);
            $this->store($comments);
        }

        $this->info("Stored {$videos->count()} videos and {$comments->count()} comments.");

        return self::SUCCESS;
    }

    /**
     * Map Apify items to raw_posts rows, skipping items without an id and duplicates.
     *
     * @param  list<array<string, mixed>>  $items
     * @param  callable(array<string, mixed>): array<string, mixed>  $fields
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(array $items, string $idKey, callable $fields): Collection
    {
        return collect($items)
            ->filter(fn (array $item) => filled($item[$idKey] ?? null))
            ->map(fn (array $item) => [
                'platform' => 'tiktok',
                'platform_post_id' => (string) $item[$idKey],
                'text' => $item['text'] ?? null,
                'posted_at' => $this->postedAt($item),
                'raw' => json_encode($item),
                ...$fields($item),
            ])
            // Same video can match several queries; Postgres upsert rejects duplicate keys in one statement.
            ->unique('platform_post_id')
            ->values();
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function postedAt(array $item): ?Carbon
    {
        return match (true) {
            isset($item['createTimeISO']) => Carbon::parse($item['createTimeISO'])->utc(),
            isset($item['createTime']) => Carbon::createFromTimestampUTC($item['createTime']),
            default => null,
        };
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    private function store(Collection $rows): void
    {
        $rows->chunk(500)->each(fn (Collection $chunk) => RawPost::upsert(
            $chunk->values()->all(),
            ['platform', 'platform_post_id'],
            ['likes', 'comments', 'shares', 'views', 'raw'],
        ));
    }
}
