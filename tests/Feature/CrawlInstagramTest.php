<?php

use App\Models\RawPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

// Item shapes copied from real Apify output (trimmed).
function instagramPost(array $overrides = []): array
{
    return [
        'id' => '4042320103126777201',
        'shortCode' => 'DgZNLd3Sr1x',
        'caption' => 'Jalan di Tanggul berlubang parah #jember',
        'url' => 'https://www.instagram.com/p/DgZNLd3Sr1x/',
        'timestamp' => '2026-12-01T05:16:41.000Z',
        'ownerUsername' => 'jember.keras',
        'type' => 'Image',
        'likesCount' => 485,
        'commentsCount' => 52,
        'locationName' => 'Alun-Alun Tanggul',
        ...$overrides,
    ];
}

beforeEach(function () {
    config(['services.apify.token' => 'test-token']);
    Http::preventStrayRequests();

    $this->hashtagPosts = [
        instagramPost(),
        instagramPost(['shortCode' => 'NoComments1', 'url' => 'https://www.instagram.com/p/NoComments1/', 'commentsCount' => 0, 'likesCount' => -1]),
    ];
    $this->profilePosts = [
        instagramPost(),
        // Hashtag metadata item: has an id but no shortCode, must be skipped.
        ['id' => 'jalanrusakjember', 'url' => 'https://www.instagram.com/explore/tags/jalanrusakjember'],
    ];
    $this->instagramComments = [[
        'id' => '18116882819612266',
        'text' => 'Sudah lapor berkali-kali tidak diperbaiki',
        'postUrl' => 'https://www.instagram.com/p/DgZNLd3Sr1x/',
        'timestamp' => '2026-12-01T08:51:06.000Z',
        'ownerUsername' => 'warga_tanggul',
        'likesCount' => 2,
    ]];

    Http::fake([
        // Same post twice (hashtag + profile overlap) and a post with no comments.
        'api.apify.com/v2/acts/apify~instagram-hashtag-scraper/*' => fn () => Http::response($this->hashtagPosts),
        'api.apify.com/v2/acts/apify~instagram-scraper/*' => fn () => Http::response($this->profilePosts),
        'api.apify.com/v2/acts/apify~instagram-comment-scraper/*' => fn () => Http::response($this->instagramComments),
    ]);
});

it('stores instagram posts and comments in raw_posts', function () {
    $this->artisan('crawl:instagram', ['--q' => ['#jember', '@jember.keras']])
        ->expectsOutputToContain('Stored 2 posts and 1 comments.')
        ->assertSuccessful();

    $post = RawPost::where('platform_post_id', 'DgZNLd3Sr1x')->sole();
    expect($post->platform)->toBe('instagram')
        ->and($post->text)->toBe('Jalan di Tanggul berlubang parah #jember')
        ->and($post->author_handle)->toBe('jember.keras')
        ->and($post->media_type)->toBe('image')
        ->and($post->likes)->toBe(485)
        ->and($post->location_name)->toBe('Alun-Alun Tanggul')
        ->and($post->posted_at->toIso8601String())->toBe('2026-12-01T05:16:41+00:00');

    expect(RawPost::where('platform_post_id', 'NoComments1')->sole()->likes)->toBeNull();

    $comment = RawPost::where('media_type', 'comment')->sole();
    expect($comment->parent_post_id)->toBe('DgZNLd3Sr1x')
        ->and($comment->author_handle)->toBe('warga_tanggul');

    Http::assertSent(fn ($request) => str_contains($request->url(), 'instagram-hashtag-scraper') && $request['hashtags'] === ['jember']);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'apify~instagram-scraper')
        && $request['directUrls'] === ['https://www.instagram.com/jember.keras/']);
    // Only the post that has comments is sent to the comment scraper.
    Http::assertSent(fn ($request) => str_contains($request->url(), 'comment-scraper')
        && $request['directUrls'] === ['https://www.instagram.com/p/DgZNLd3Sr1x/']);
});

it('skips comments on quiet Instagram videos while keeping image comments', function () {
    $this->hashtagPosts = [
        instagramPost(['shortCode' => 'quiet', 'type' => 'Video', 'url' => 'https://www.instagram.com/reel/quiet/',
            'videoPlayCount' => 500, 'commentsCount' => 2, 'sharesCount' => 1]),
        instagramPost(['shortCode' => 'discussed', 'type' => 'Video', 'url' => 'https://www.instagram.com/reel/discussed/',
            'videoPlayCount' => 12_000, 'commentsCount' => 3]),
        instagramPost(['shortCode' => 'image', 'type' => 'Image', 'url' => 'https://www.instagram.com/p/image/']),
    ];
    $this->instagramComments = [];

    $this->artisan('crawl:instagram', ['--q' => ['#jember']])->assertSuccessful();

    expect(RawPost::where('media_type', 'video')->count())->toBe(2);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'instagram-comment-scraper')
        && $request['directUrls'] === ['https://www.instagram.com/reel/discussed/', 'https://www.instagram.com/p/image/']);
});

it('passes --days to the profile scraper and filters old hashtag posts', function () {
    $this->travelTo('2026-12-20');

    $this->artisan('crawl:instagram', ['--q' => ['#jember', '@pemkabjember'], '--days' => 7])
        ->expectsOutputToContain('Skipped 2 posts older than 7 days.')
        ->assertSuccessful();

    expect(RawPost::count())->toBe(0);
    Http::assertSent(fn ($request) => ($request['onlyPostsNewerThan'] ?? null) === '7 days');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'comment-scraper'));
});

it('warns about keyword queries and fails when nothing is left', function () {
    $this->artisan('crawl:instagram', ['--q' => ['jalan rusak jember']])
        ->expectsOutputToContain('Instagram has no keyword search')
        ->assertFailed();

    Http::assertNothingSent();
});

it('does not duplicate posts when crawled twice', function () {
    $this->artisan('crawl:instagram', ['--q' => ['#jember']])->assertSuccessful();
    $this->artisan('crawl:instagram', ['--q' => ['#jember']])->assertSuccessful();

    expect(RawPost::count())->toBe(3);
});
