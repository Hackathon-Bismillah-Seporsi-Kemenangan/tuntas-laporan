<?php

namespace App\Console\Commands;

use App\Services\Apify;
use App\Services\VideoTrend;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Support\Str;

#[Signature('crawl:threads
    {--q=* : Keyword, #hashtag, or @profile (repeatable)}
    {--limit=50 : Posts per keyword or profile, min 10}
    {--comments=20 : Replies per post, 0 to skip, min 10}
    {--days=0 : Only keep posts from the last N days, 0 for all}')]
#[Description('Crawl Threads posts and their replies via Apify into raw_posts')]
class CrawlThreads extends CrawlCommand
{
    // @jember.keras and @pemkabjember have no Threads profile. Phrases like "banjir jember" return nothing, so the keyword is one word.
    private const DEFAULT_QUERIES = ['@infojember', 'jember'];

    // The actors reject limits below 10.
    private const MIN_LIMIT = 10;

    // The replies actor takes at most 20 post links per run.
    private const POSTS_PER_REPLY_RUN = 20;

    /**
     * Execute the console command.
     */
    public function handle(Apify $apify, VideoTrend $trend): int
    {
        if (! $this->hasToken()) {
            return self::FAILURE;
        }

        ['hashtags' => $hashtags, 'profiles' => $profiles, 'searchQueries' => $searches] = $this->queries(self::DEFAULT_QUERIES);
        // Threads search treats #tag and tag the same.
        $keywords = [...$hashtags, ...$searches];
        $limit = max(self::MIN_LIMIT, (int) $this->option('limit'));

        if ($phrases = array_filter($keywords, fn (string $keyword) => str_contains($keyword, ' '))) {
            $this->warn('Threads search without login usually finds nothing for phrases: '.implode(', ', $phrases).'. Prefer single words.');
        }

        $this->info('Fetching posts...');
        $items = [];

        if ($keywords) {
            $items = $apify->run('futurizerush/meta-threads-scraper', array_filter([
                'mode' => 'search',
                'keywords' => $keywords,
                'search_filter' => 'recent',
                'max_posts' => $limit,
                'start_date' => $this->days() ? "{$this->days()} days" : null,
            ]));
        }

        if ($profiles) {
            $items = [...$items, ...$apify->run('futurizerush/meta-threads-scraper', [
                'mode' => 'user',
                'usernames' => $profiles,
                'max_posts' => $limit,
            ])];
        }

        // post_code is the id in post URLs, which is also how replies point back to their post.
        $posts = $this->rows('threads', $items, 'post_code', fn (array $item) => [
            ...$this->fields($item),
            'parent_post_id' => null,
            'author_handle' => $item['username'] ?? null,
            'url' => $item['post_url'] ?? null,
            'views' => $this->count($item['view_count'] ?? null),
            'media_type' => Str::lower($item['media_type'] ?? 'text'),
        ]);
        $posts = $this->keepRecent($posts, 'posts');
        $this->store($posts);

        $replies = collect();
        // Posts without replies are skipped so we don't pay for empty runs.
        $postUrls = $this->discussionCandidates($posts, $trend)
            ->filter(fn (array $row) => $row['url'] && $row['comments'] !== 0)->pluck('url')->values();

        if ((int) $this->option('comments') > 0 && $postUrls->isNotEmpty()) {
            $this->info("Fetching replies for {$postUrls->count()} posts...");

            foreach ($postUrls->chunk(self::POSTS_PER_REPLY_RUN) as $chunk) {
                // The actor also returns each original post (item_type original_post, no reply_id); rows() drops those.
                $replies = $replies->concat($this->rows('threads', $apify->run('futurizerush/threads-replies-scraper', [
                    'post_urls' => $chunk->map(fn (string $url) => ['url' => $url])->values()->all(),
                    'max_replies' => max(self::MIN_LIMIT, (int) $this->option('comments')),
                ]), 'reply_id', fn (array $item) => [
                    ...$this->fields($item),
                    'parent_post_id' => Str::match('~/post/([^/?]+)~', $item['source_post_url'] ?? '') ?: null,
                    'author_handle' => $item['author_username'] ?? null,
                    'url' => $item['reply_url'] ?? null,
                    'views' => null,
                    'media_type' => 'comment',
                ]));
            }

            $replies = $replies->unique('platform_post_id')->values();
            $this->store($replies);
        }

        $this->info("Stored {$posts->count()} posts and {$replies->count()} replies.");

        return self::SUCCESS;
    }

    /**
     * Fields named the same in post and reply items.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function fields(array $item): array
    {
        return [
            'text' => $item['text_content'] ?? null,
            'posted_at' => $this->parseTime($item['created_at'] ?? null),
            'likes' => $this->count($item['like_count'] ?? null),
            'comments' => $this->count($item['reply_count'] ?? null),
            'shares' => $this->shares($item),
        ];
    }

    /**
     * Threads splits spreading into reposts, quotes and sends; all of them count as shares.
     *
     * @param  array<string, mixed>  $item
     */
    private function shares(array $item): ?int
    {
        $counts = array_filter(array_map(fn (string $key) => $this->count($item[$key] ?? null),
            ['repost_count', 'quote_count', 'share_count']), fn (?int $count) => $count !== null);

        return $counts === [] ? null : array_sum($counts);
    }
}
