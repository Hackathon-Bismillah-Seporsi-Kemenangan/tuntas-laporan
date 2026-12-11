<?php

namespace App\Console\Commands;

use App\Services\Apify;
use App\Services\VideoTrend;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Support\Str;

#[Signature('crawl:instagram
    {--q=* : #hashtag or @profile (repeatable)}
    {--limit=50 : Posts per hashtag or profile}
    {--comments=20 : Comments per post, 0 to skip}
    {--days=0 : Only keep posts from the last N days, 0 for all}')]
#[Description('Crawl Instagram posts and their comments via Apify into raw_posts')]
class CrawlInstagram extends CrawlCommand
{
    // Local news accounts carry incidents and complaint comments; plain #jember is mostly entertainment.
    private const DEFAULT_QUERIES = ['@infojember', '@jember.keras', '@pemkabjember', '#infojember'];

    /**
     * Execute the console command.
     */
    public function handle(Apify $apify, VideoTrend $trend): int
    {
        if (! $this->hasToken()) {
            return self::FAILURE;
        }

        ['hashtags' => $hashtags, 'profiles' => $profiles, 'searchQueries' => $searches] = $this->queries(self::DEFAULT_QUERIES);

        if ($searches) {
            $this->warn('Instagram has no keyword search for posts, skipped: '.implode(', ', $searches).'. Use #hashtag or @profile.');
        }

        if (! $hashtags && ! $profiles) {
            $this->error('Nothing to crawl. Pass --q="#hashtag" or --q="@profile".');

            return self::FAILURE;
        }

        $this->info('Fetching posts...');
        $items = [];
        $limit = (int) $this->option('limit');

        if ($hashtags) {
            $items = $apify->run('apify/instagram-hashtag-scraper', [
                'hashtags' => $hashtags,
                'resultsType' => 'posts',
                'resultsLimit' => $limit,
            ]);
        }

        if ($profiles) {
            // The general scraper returns hashtag metadata (not posts) for hashtag URLs, so it is only used for profiles.
            $items = [...$items, ...$apify->run('apify/instagram-scraper', array_filter([
                'directUrls' => array_map(fn (string $handle) => "https://www.instagram.com/{$handle}/", $profiles),
                'resultsType' => 'posts',
                'resultsLimit' => $limit,
                'onlyPostsNewerThan' => $this->days() ? "{$this->days()} days" : null,
            ]))];
        }

        // shortCode is the id in post URLs, which is also how comments point back to their post.
        $posts = $this->rows('instagram', $items, 'shortCode', fn (array $item) => [
            'parent_post_id' => null,
            'author_handle' => $item['ownerUsername'] ?? null,
            'text' => $item['caption'] ?? null,
            'url' => $item['url'] ?? null,
            'posted_at' => $this->parseTime($item['timestamp'] ?? null),
            'likes' => $this->count($item['likesCount'] ?? null),
            'comments' => $this->count($item['commentsCount'] ?? null),
            'shares' => $this->count($item['sharesCount'] ?? null),
            'views' => $this->count($item['videoPlayCount'] ?? $item['videoViewCount'] ?? null),
            'media_type' => Str::lower($item['type'] ?? 'post'),
        ]);
        $posts = $this->keepRecent($posts, 'posts');
        $this->store($posts);

        $comments = collect();
        // Posts without comments are skipped so we don't pay for empty comment runs.
        $postUrls = $this->discussionCandidates($posts, $trend)
            ->filter(fn (array $row) => $row['url'] && $row['comments'] !== 0)->pluck('url')->values();

        if ((int) $this->option('comments') > 0 && $postUrls->isNotEmpty()) {
            $this->info("Fetching comments for {$postUrls->count()} posts...");
            $comments = $this->rows('instagram', $apify->run('apify/instagram-comment-scraper', [
                'directUrls' => $postUrls->all(),
                'resultsLimit' => (int) $this->option('comments'),
            ]), 'id', fn (array $item) => [
                'parent_post_id' => Str::match('~/(?:p|reel|tv)/([^/?]+)~', $item['postUrl'] ?? '') ?: null,
                'author_handle' => $item['ownerUsername'] ?? null,
                'url' => $item['postUrl'] ?? null,
                'posted_at' => $this->parseTime($item['timestamp'] ?? null),
                'likes' => $this->count($item['likesCount'] ?? null),
                'comments' => $this->count($item['repliesCount'] ?? null),
                'shares' => null,
                'views' => null,
                'media_type' => 'comment',
            ]);
            $this->store($comments);
        }

        $this->info("Stored {$posts->count()} posts and {$comments->count()} comments.");

        return self::SUCCESS;
    }
}
