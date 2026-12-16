<?php

namespace App\Console\Commands;

use App\Models\RawPost;
use App\Services\VideoTrend;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Shared steps for crawl:* commands: query parsing, mapping Apify items to raw_posts rows, date filter, upsert.
 */
abstract class CrawlCommand extends Command
{
    protected function hasToken(): bool
    {
        if (config('services.apify.token')) {
            return true;
        }

        $this->error('apify token not set right now, set first');

        return false;
    }

    /**
     * Split --q values into hashtags (#), profiles (@) and plain search queries, without their prefix.
     *
     * @param  list<string>  $defaults
     * @return array{hashtags: list<string>, profiles: list<string>, searchQueries: list<string>}
     */
    protected function queries(array $defaults): array
    {
        $grouped = collect($this->option('q') ?: $defaults)->filter()->groupBy(fn (string $query) => match ($query[0]) {
            '#' => 'hashtags',
            '@' => 'profiles',
            default => 'searchQueries',
        });

        return [
            'hashtags' => $grouped->get('hashtags', collect())->map(fn (string $tag) => ltrim($tag, '#'))->all(),
            'profiles' => $grouped->get('profiles', collect())->map(fn (string $handle) => ltrim($handle, '@'))->all(),
            'searchQueries' => $grouped->get('searchQueries', collect())->all(),
        ];
    }

    protected function days(): int
    {
        return max(0, (int) $this->option('days'));
    }

    /**
     * Map Apify items to raw_posts rows, skipping items without an id and duplicates.
     *
     * @param  list<array<string, mixed>>  $items
     * @param  callable(array<string, mixed>): array<string, mixed>  $fields
     * @return Collection<int, array<string, mixed>>
     */
    protected function rows(string $platform, array $items, string $idKey, callable $fields): Collection
    {
        return collect($items)
            ->filter(fn (array $item) => filled($item[$idKey] ?? null))
            ->map(fn (array $item) => [
                'platform' => $platform,
                'platform_post_id' => (string) $item[$idKey],
                'text' => $item['text'] ?? null,
                'location_name' => self::locationName($item),
                ...$fields($item),
            ])
            // Same post can match several queries; Postgres upsert rejects duplicate keys in one statement.
            ->unique('platform_post_id')
            ->values();
    }

    /**
     * The place tag the author attached (Instagram location, TikTok POI), if any.
     *
     * @param  array<string, mixed>  $item
     */
    protected static function locationName(array $item): ?string
    {
        $location = $item['locationMeta']['address'] ?? $item['locationName'] ?? null;

        return is_string($location) && $location !== '' ? mb_substr($location, 0, 255) : null;
    }

    /**
     * Drop posts older than --days. Done before fetching comments so we don't pay for comments on old posts.
     *
     * @param  Collection<int, array<string, mixed>>  $posts
     * @return Collection<int, array<string, mixed>>
     */
    protected function keepRecent(Collection $posts, string $noun): Collection
    {
        if ($this->days() === 0) {
            return $posts;
        }

        $since = now()->subDays($this->days());
        [$recent, $old] = $posts->partition(fn (array $row) => $row['posted_at']?->gte($since));
        $this->info("Skipped {$old->count()} {$noun} older than {$this->days()} days.");

        return $recent->values();
    }

    /**
     * Keep non-video posts and videos with enough evidence of public attention for comment fetching.
     * All parent posts are stored before this check so a later crawl can observe rising metrics.
     *
     * @param  Collection<int, array<string, mixed>>  $posts
     * @return Collection<int, array<string, mixed>>
     */
    protected function discussionCandidates(Collection $posts, VideoTrend $trend): Collection
    {
        [$eligible, $quietVideos] = $posts->partition(fn (array $row) => $row['media_type'] !== 'video'
            || $trend->qualifies($row['platform'], $row['views'], $row['comments'], $row['shares'], $row['likes']));

        if ($quietVideos->isNotEmpty()) {
            $this->info("Skipped comment fetching for {$quietVideos->count()} videos below the trend threshold.");
        }

        return $eligible->values();
    }

    /**
     * Counts from Apify can be missing or -1 (hidden like counts on Instagram).
     */
    protected function count(mixed $value): ?int
    {
        return is_int($value) && $value >= 0 ? $value : null;
    }

    protected function parseTime(?string $iso): ?Carbon
    {
        return $iso ? Carbon::parse($iso)->utc() : null;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    protected function store(Collection $rows): void
    {
        $rows->chunk(500)->each(function (Collection $chunk) {
            $existing = RawPost::where('platform', $chunk->first()['platform'])
                ->whereIn('platform_post_id', $chunk->pluck('platform_post_id'))
                ->get(['platform_post_id', 'text', 'processed'])
                ->keyBy('platform_post_id');

            $updated = $chunk->map(function (array $row) use ($existing) {
                $previous = $existing->get($row['platform_post_id']);

                // shortcut: parent edits do not requeue existing comments; add child invalidation if their context changes often.
                return [
                    ...$row,
                    'processed' => $previous && $previous->text === $row['text'] ? $previous->processed : false,
                ];
            });

            RawPost::upsert($updated->all(), ['platform', 'platform_post_id'],
                ['text', 'processed', 'likes', 'comments', 'shares', 'views', 'media_type', 'location_name']);
        });
    }
}
