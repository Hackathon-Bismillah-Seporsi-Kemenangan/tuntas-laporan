<?php

use App\Models\RawPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

// Item shapes copied from real Apify output (trimmed).
function threadsPost(array $overrides = []): array
{
    return [
        'post_code' => 'Dfy48HfkxJA',
        'post_url' => 'https://www.threads.com/@dwiwilis24/post/Dfy48HfkxJA',
        'username' => 'dwiwilis24',
        'text_content' => 'Jember badai 🥲',
        'created_at' => '2026-11-16T08:07:57+00:00',
        'media_type' => 'video',
        'like_count' => 114,
        'reply_count' => 16,
        'repost_count' => 2,
        'quote_count' => 1,
        'share_count' => 3,
        'view_count' => 5330,
        ...$overrides,
    ];
}

beforeEach(function () {
    config(['services.apify.token' => 'test-token']);
    Http::preventStrayRequests();

    $this->threadsPosts = [
        threadsPost(),
        threadsPost(['post_code' => 'NoReplies01', 'post_url' => 'https://www.threads.com/@infojember/post/NoReplies01', 'reply_count' => 0]),
    ];
    $this->threadReplies = [
        // The actor repeats the original post; it has no reply_id and must not be stored as a reply.
        ['item_type' => 'original_post', 'post_code' => 'Dfy48HfkxJA', 'reply_id' => null, 'source_post_url' => 'https://www.threads.com/@dwiwilis24/post/Dfy48HfkxJA', 'text_content' => 'Jember badai 🥲'],
        ['item_type' => 'reply', 'reply_id' => 'Dfy5XP5k8Ua', 'reply_url' => 'https://www.threads.com/@dinavers._/post/Dfy5XP5k8Ua',
            'source_post_url' => 'https://www.threads.com/@dwiwilis24/post/Dfy48HfkxJA', 'author_username' => 'dinavers._',
            'text_content' => 'Tau pohon gede yang di semanggi, roboh jebol seakar akarnya', 'created_at' => '2026-11-16T09:30:12.000Z', 'like_count' => 15, 'reply_count' => 1,
            'repost_count' => 0, 'quote_count' => 0, 'share_count' => 2],
    ];

    Http::fake([
        // Search and profile runs both return the same post, plus one without replies.
        'api.apify.com/v2/acts/futurizerush~meta-threads-scraper/*' => fn () => Http::response($this->threadsPosts),
        'api.apify.com/v2/acts/futurizerush~threads-replies-scraper/*' => fn () => Http::response($this->threadReplies),
    ]);
});

it('stores threads posts and replies in raw_posts', function () {
    $this->artisan('crawl:threads', ['--q' => ['jember', '@infojember']])
        ->expectsOutputToContain('Stored 2 posts and 1 replies.')
        ->assertSuccessful();

    $post = RawPost::where('platform_post_id', 'Dfy48HfkxJA')->sole();
    expect($post->platform)->toBe('threads')
        ->and($post->text)->toBe('Jember badai 🥲')
        ->and($post->author_handle)->toBe('dwiwilis24')
        ->and($post->media_type)->toBe('video')
        ->and($post->posted_at->toIso8601String())->toBe('2026-11-16T08:07:57+00:00')
        ->and([$post->likes, $post->comments, $post->shares, $post->views])->toBe([114, 16, 6, 5330]);

    $reply = RawPost::where('platform_post_id', 'Dfy5XP5k8Ua')->sole();
    expect($reply->parent_post_id)->toBe('Dfy48HfkxJA')
        ->and($reply->media_type)->toBe('comment')
        ->and($reply->author_handle)->toBe('dinavers._')
        ->and($reply->text)->toStartWith('Tau pohon gede')
        ->and([$reply->likes, $reply->shares, $reply->views])->toBe([15, 2, null]);

    expect(RawPost::count())->toBe(3);

    // Only the post with replies is sent to the replies actor; search and profile go to separate runs.
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'threads-replies-scraper')
        && $request['post_urls'] === [['url' => 'https://www.threads.com/@dwiwilis24/post/Dfy48HfkxJA']]
        && $request['max_replies'] === 20);
    Http::assertSent(fn (Request $request) => ($request['mode'] ?? null) === 'search' && $request['keywords'] === ['jember'] && $request['search_filter'] === 'recent');
    Http::assertSent(fn (Request $request) => ($request['mode'] ?? null) === 'user' && $request['usernames'] === ['infojember']);
});

it('skips replies on quiet Threads videos while keeping text replies', function () {
    $this->threadsPosts = [
        threadsPost(['post_code' => 'quiet', 'post_url' => 'https://www.threads.com/post/quiet',
            'view_count' => 500, 'like_count' => 5, 'reply_count' => 2, 'repost_count' => 1, 'quote_count' => 0, 'share_count' => 0]),
        threadsPost(['post_code' => 'discussed', 'post_url' => 'https://www.threads.com/post/discussed',
            'view_count' => 500, 'reply_count' => 10, 'repost_count' => 1, 'quote_count' => 0, 'share_count' => 0]),
        threadsPost(['post_code' => 'text', 'post_url' => 'https://www.threads.com/post/text',
            'media_type' => 'text']),
    ];
    $this->threadReplies = [];

    $this->artisan('crawl:threads', ['--q' => ['jember']])->assertSuccessful();

    expect(RawPost::where('media_type', 'video')->count())->toBe(2);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'threads-replies-scraper')
        && $request['post_urls'] === [
            ['url' => 'https://www.threads.com/post/discussed'],
            ['url' => 'https://www.threads.com/post/text'],
        ]);
});

it('passes --days to search, raises limits to the actor minimum and filters old profile posts', function () {
    $this->artisan('crawl:threads', ['--q' => ['#banjir', '@infojember'], '--days' => 7, '--limit' => 5, '--comments' => 5])
        ->expectsOutputToContain('Skipped 2 posts older than 7 days.')
        ->assertSuccessful();

    Http::assertSent(fn (Request $request) => ($request['mode'] ?? null) === 'search'
        && $request['keywords'] === ['banjir'] && $request['start_date'] === '7 days' && $request['max_posts'] === 10);
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'threads-replies-scraper'));
    expect(RawPost::count())->toBe(0);
});

it('warns that phrases rarely match', function () {
    $this->artisan('crawl:threads', ['--q' => ['banjir jember'], '--comments' => 0])
        ->expectsOutputToContain('usually finds nothing for phrases: banjir jember')
        ->assertSuccessful();
});

it('does not duplicate rows when run twice', function () {
    $this->artisan('crawl:threads')->assertSuccessful();
    $this->artisan('crawl:threads')->assertSuccessful();

    expect(RawPost::count())->toBe(3);
});
