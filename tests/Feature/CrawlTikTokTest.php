<?php

use App\Models\RawPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.apify.token' => 'test-token']);
    Http::preventStrayRequests();

    $video = [
        'id' => '7300000000000000001',
        'text' => 'Jalan di Ambulu rusak parah',
        'createTimeISO' => '2026-11-29T10:00:00.000Z',
        'webVideoUrl' => 'https://www.tiktok.com/@warga/video/7300000000000000001',
        'authorMeta' => ['name' => 'warga'],
        'diggCount' => 120,
        'commentCount' => 15,
        'shareCount' => 3,
        'playCount' => 5000,
    ];

    Http::fake([
        // Same video returned by two queries, plus an Apify error item without id.
        'api.apify.com/v2/acts/clockworks~tiktok-scraper/*' => Http::response([$video, $video, ['error' => 'blocked']]),
        'api.apify.com/v2/acts/clockworks~tiktok-comments-scraper/*' => Http::response([[
            'cid' => '7300000000000000999',
            'text' => 'Betul, sudah 3 bulan tidak diperbaiki',
            'createTime' => 1764410400,
            'videoWebUrl' => 'https://www.tiktok.com/@warga/video/7300000000000000001',
            'uniqueId' => 'tetangga',
            'diggCount' => 7,
        ]]),
    ]);
});

it('stores tiktok videos and comments in raw_posts', function () {
    $this->artisan('crawl:tiktok', ['--q' => ['#jember', 'jalan rusak jember']])
        ->expectsOutputToContain('Stored 1 videos and 1 comments.')
        ->assertSuccessful();

    $video = RawPost::where('media_type', 'video')->sole();
    expect($video->platform_post_id)->toBe('7300000000000000001')
        ->and($video->author_handle)->toBe('warga')
        ->and($video->views)->toBe(5000)
        ->and($video->posted_at->toIso8601String())->toBe('2026-11-29T10:00:00+00:00');

    $comment = RawPost::where('media_type', 'comment')->sole();
    expect($comment->parent_post_id)->toBe('7300000000000000001')
        ->and($comment->author_handle)->toBe('tetangga');

    Http::assertSent(fn ($request) => str_contains($request->url(), 'tiktok-scraper')
        && $request['hashtags'] === ['jember']
        && $request['searchQueries'] === ['jalan rusak jember']);
});

it('maps @profile and skips videos older than --days before fetching comments', function () {
    $this->travelTo('2026-12-30');

    $this->artisan('crawl:tiktok', ['--q' => ['@wadulguse'], '--days' => 7])
        ->expectsOutputToContain('Skipped 1 videos older than 7 days.')
        ->expectsOutputToContain('Stored 0 videos and 0 comments.')
        ->assertSuccessful();

    expect(RawPost::count())->toBe(0);
    Http::assertSent(fn ($request) => $request['profiles'] === ['wadulguse']
        && $request['hashtags'] === [] && $request['searchQueries'] === []);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'comments-scraper'));
});

it('keeps videos inside --days', function () {
    $this->travelTo('2026-12-01');

    $this->artisan('crawl:tiktok', ['--days' => 7])
        ->expectsOutputToContain('Stored 1 videos and 1 comments.')
        ->assertSuccessful();
});

it('does not duplicate posts when crawled twice', function () {
    $this->artisan('crawl:tiktok')->assertSuccessful();
    RawPost::query()->update(['processed' => true]);
    $this->artisan('crawl:tiktok')->assertSuccessful();

    expect(RawPost::count())->toBe(2)
        ->and(RawPost::where('processed', false)->count())->toBe(0);
});

it('marks edited text for classification again', function () {
    RawPost::create(['platform' => 'tiktok', 'platform_post_id' => '7300000000000000001',
        'media_type' => 'video', 'text' => 'Teks lama', 'processed' => true]);

    $this->artisan('crawl:tiktok', ['--comments' => 0])->assertSuccessful();

    $video = RawPost::sole();
    expect($video->text)->toBe('Jalan di Ambulu rusak parah')
        ->and($video->processed)->toBeFalse();
});

it('fails without an apify token', function () {
    config(['services.apify.token' => null]);

    $this->artisan('crawl:tiktok')->assertFailed();
    Http::assertNothingSent();
});
