<?php

namespace App\Console\Commands;

use App\Services\Apify;
use App\Services\VideoTrend;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

#[Signature('crawl:tiktok
    {--q=* : Search query, #hashtag, or @profile (repeatable)}
    {--limit=50 : Videos per query, hashtag, or profile}
    {--comments=20 : Comments per video, 0 to skip}
    {--days=0 : Only keep videos posted in the last N days, 0 for all}')]
#[Description('Crawl TikTok videos and their comments via Apify into raw_posts')]
class CrawlTikTok extends CrawlCommand
{
    // Complaint phrases return far more relevant posts than plain #jember, which is mostly entertainment.
    private const DEFAULT_QUERIES = ['jalan rusak jember', 'banjir jember', 'pdam jember', 'keluhan warga jember'];

    /**
     * Execute the console command.
     */
    public function handle(Apify $apify, VideoTrend $trend): int
    {
        if (! $this->hasToken()) {
            return self::FAILURE;
        }

        $this->info('Fetching videos...');
        $videos = $this->rows('tiktok', $apify->run('clockworks/tiktok-scraper', [
            ...$this->queries(self::DEFAULT_QUERIES),
            'resultsPerPage' => (int) $this->option('limit'),
            'shouldDownloadVideos' => false,
            'shouldDownloadCovers' => false,
            'shouldDownloadSubtitles' => false,
        ]), 'id', fn (array $item) => [
            'parent_post_id' => null,
            'author_handle' => $item['authorMeta']['name'] ?? null,
            'url' => $item['webVideoUrl'] ?? null,
            'posted_at' => $this->postedAt($item),
            'likes' => $this->count($item['diggCount'] ?? null),
            'comments' => $this->count($item['commentCount'] ?? null),
            'shares' => $this->count($item['shareCount'] ?? null),
            'views' => $this->count($item['playCount'] ?? null),
            'media_type' => 'video',
        ]);
        $videos = $this->keepRecent($videos, 'videos');
        $this->store($videos);

        $comments = collect();
        $videoUrls = $this->discussionCandidates($videos, $trend)->pluck('url')->filter()->values();

        if ((int) $this->option('comments') > 0 && $videoUrls->isNotEmpty()) {
            $this->info("Fetching comments for {$videoUrls->count()} videos...");
            $comments = $this->rows('tiktok', $apify->run('clockworks/tiktok-comments-scraper', [
                'postURLs' => $videoUrls->all(),
                'commentsPerPost' => (int) $this->option('comments'),
                'maxRepliesPerComment' => 0,
            ]), 'cid', fn (array $item) => [
                'parent_post_id' => $item['awemeId'] ?? (Str::match('~/video/(\d+)~', $item['videoWebUrl'] ?? '') ?: null),
                'author_handle' => $item['uniqueId'] ?? null,
                'url' => $item['videoWebUrl'] ?? null,
                'posted_at' => $this->postedAt($item),
                'likes' => $this->count($item['diggCount'] ?? null),
                'comments' => $this->count($item['replyCommentTotal'] ?? null),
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
     * @param  array<string, mixed>  $item
     */
    private function postedAt(array $item): ?Carbon
    {
        return isset($item['createTime']) && ! isset($item['createTimeISO'])
            ? Carbon::createFromTimestampUTC($item['createTime'])
            : $this->parseTime($item['createTimeISO'] ?? null);
    }
}
