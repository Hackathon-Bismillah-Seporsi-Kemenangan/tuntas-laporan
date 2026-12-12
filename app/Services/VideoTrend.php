<?php

namespace App\Services;

use App\Models\Post;
use App\Models\RawPost;
use Illuminate\Database\Eloquent\Builder;

/**
 * A configurable engagement signal, not a claim that a platform marked a video as trending.
 */
class VideoTrend
{
    private const METRICS = ['views', 'likes', 'comments', 'shares'];

    private const FRESHNESS_DAYS = 3;

    /**
     * @param  float  $factor  Multiplies every threshold, e.g. 3 for "three times the trending level".
     */
    public function qualifies(string $platform, ?int $views, ?int $comments, ?int $shares, ?int $likes = null, float $factor = 1): bool
    {
        $thresholds = config("jember.video_trending.{$platform}");

        if (! is_array($thresholds)) {
            return false;
        }

        $counts = compact('views', 'likes', 'comments', 'shares');

        foreach (self::METRICS as $metric) {
            if ($counts[$metric] !== null && $counts[$metric] >= $thresholds[$metric] * $factor) {
                return true;
            }
        }

        return false;
    }

    /**
     * Most attention first, newer reports favored: views, likes, comments and shares of the source post, each
     * divided by its platform threshold so a big TikTok video and a big Threads post compare fairly, then
     * divided by 1 + age / FRESHNESS_DAYS so a report that many days old counts half.
     *
     * @param  Builder<Post>  $posts
     */
    public function orderByAttention(Builder $posts): void
    {
        $cases = [];
        $bindings = [];

        foreach (config('jember.video_trending') as $platform => $thresholds) {
            $cases[] = 'when ? then '.collect(self::METRICS)->map(fn (string $metric) => "coalesce(raw_posts.{$metric}, 0) / cast(? as float)")->join(' + ');
            $bindings = [...$bindings, $platform, ...array_map(fn (string $metric) => $thresholds[$metric], self::METRICS)];
        }

        $ageInDays = $posts->getConnection()->getDriverName() === 'sqlite'
            ? 'julianday(?) - julianday(posts.posted_at)'
            : 'extract(epoch from (cast(? as timestamptz) - posts.posted_at)) / 86400';

        $posts->orderByRaw('coalesce((select case raw_posts.platform '.implode(' ', $cases).' else 0 end from raw_posts where raw_posts.id = posts.raw_post_id), 0)'
            .' / (1 + ('.$ageInDays.') / '.self::FRESHNESS_DAYS.') desc', [...$bindings, now()->toIso8601String()]);
    }

    /**
     * Match the same attention thresholds in SQL so report pagination can rank qualifying videos first.
     *
     * @param  Builder<RawPost>  $query
     */
    public function constrainRawVideoQuery(Builder $query): void
    {
        $query->where('media_type', 'video')->where(function (Builder $platforms) {
            foreach (config('jember.video_trending') as $platform => $thresholds) {
                $platforms->orWhere(function (Builder $candidate) use ($platform, $thresholds) {
                    $candidate->where('platform', $platform)->where(function (Builder $metrics) use ($thresholds) {
                        foreach (self::METRICS as $metric) {
                            $metrics->orWhere($metric, '>=', $thresholds[$metric]);
                        }
                    });
                });
            }
        });
    }
}
