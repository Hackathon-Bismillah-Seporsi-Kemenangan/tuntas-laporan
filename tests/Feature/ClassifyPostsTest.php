<?php

use App\Enums\Category;
use App\Enums\Urgency;
use App\Models\Post;
use App\Models\RawPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['jember.author_hash_salt' => 'test-salt', 'services.llm.url' => 'http://llm.test/v1']);
    Http::preventStrayRequests();

    $this->video = RawPost::create(['platform' => 'tiktok', 'platform_post_id' => 'v1', 'author_handle' => 'warga', 'media_type' => 'video',
        'text' => 'Jalan depan SMP 2 Tanggul bolong parah, hubungi @warga 081234567890', 'url' => 'https://www.tiktok.com/@warga/video/1',
        'posted_at' => '2026-11-29 10:00:00', 'likes' => 120]);
    $this->comment = RawPost::create(['platform' => 'tiktok', 'platform_post_id' => 'c1', 'parent_post_id' => 'v1', 'media_type' => 'comment',
        'author_handle' => 'tetangga', 'text' => 'Betul sudah tiga bulan tidak diperbaiki', 'posted_at' => '2026-11-29 11:00:00']);
    $this->emoji = RawPost::create(['platform' => 'tiktok', 'platform_post_id' => 'c2', 'media_type' => 'comment', 'text' => '❤️❤️🔥']);
});

function llmReturns(array $items): void
{
    Http::fake(['llm.test/*' => Http::response(['choices' => [['message' => ['content' => json_encode(['items' => $items])]]]])]);
}

it('stores complaints with masked text and validated fields', function () {
    llmReturns([
        ['id' => test()->video->id, 'is_complaint' => true, 'title' => 'Jalan berlubang di depan SMP 2 Tanggul', 'category' => 'jalan_jembatan',
            'urgency' => 4, 'kecamatan' => 'tanggul', 'desa' => null, 'opd' => 'Dinas PU Bina Marga dan Sumber Daya Air', 'confidence' => 0.9],
        ['id' => test()->comment->id, 'is_complaint' => false, 'title' => '', 'category' => 'lainnya', 'urgency' => 1,
            'kecamatan' => null, 'desa' => null, 'opd' => null, 'confidence' => 0.5],
    ]);

    $this->artisan('pipeline:classify')->assertSuccessful();

    $post = Post::sole();
    expect($post->raw_post_id)->toBe($this->video->id)
        ->and($post->category)->toBe(Category::JalanJembatan)
        ->and($post->urgency)->toBe(Urgency::Tinggi)
        ->and($post->kecamatan)->toBe('Tanggul')
        ->and($post->text_masked)->toBe('Jalan depan SMP 2 Tanggul bolong parah, hubungi @[pengguna] [nomor HP]')
        ->and($post->author_hash)->toBe(hash('sha256', 'test-salt|warga'))
        ->and($post->likes)->toBe(120);

    expect(RawPost::where('processed', false)->count())->toBe(0);

    // The emoji comment never reaches the LLM; the video goes alone, the comment with its video as context.
    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => ! str_contains($request['messages'][1]['content'], '❤️')
        && str_contains($request['messages'][1]['content'], '"konteks": "Jalan depan SMP 2 Tanggul')
        && ($request['reasoning_effort'] ?? null) === 'none');
});

it('falls back on values outside the allowed lists', function () {
    llmReturns([['id' => test()->video->id, 'is_complaint' => true, 'title' => 'Jalan rusak', 'category' => 'bukan_kategori',
        'urgency' => 9, 'kecamatan' => 'Darungan', 'desa' => 'Darungan', 'opd' => 'Dinas Karangan', 'confidence' => 7]]);

    $this->artisan('pipeline:classify', ['--limit' => 1])->assertSuccessful();

    $post = Post::sole();
    expect($post->category)->toBe(Category::Lainnya)
        ->and($post->urgency)->toBe(Urgency::Sedang)
        ->and($post->kecamatan)->toBeNull()
        ->and($post->desa)->toBeNull()
        ->and($post->location_precision)->toBeNull()
        ->and($post->opd)->toBeNull()
        ->and($post->confidence)->toBe(1.0);
});

it('keeps posts pending when the LLM is down', function () {
    Http::fake(['llm.test/*' => Http::response('down', 500)]);

    $this->artisan('pipeline:classify')->assertFailed();

    expect(RawPost::where('processed', false)->count())->toBe(2);
});

it('keeps posts pending when the LLM leaves them out', function () {
    llmReturns([]);

    $this->artisan('pipeline:classify')->assertSuccessful();

    expect(RawPost::where('processed', false)->count())->toBe(2)
        ->and(Post::count())->toBe(0);
});

it('refuses to run without a hash salt', function () {
    config(['jember.author_hash_salt' => null]);

    $this->artisan('pipeline:classify')->assertFailed();
    Http::assertNothingSent();
});
