<?php

namespace App\Services;

use App\Models\RawPost;
use Illuminate\Database\Eloquent\Builder;

/**
 * A configurable engagement signal, not a claim that a platform marked a video as trending.
 */
class VideoTrend
{
    private const METRICS = ['views', 'likes', 'comments', 'shares'];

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
