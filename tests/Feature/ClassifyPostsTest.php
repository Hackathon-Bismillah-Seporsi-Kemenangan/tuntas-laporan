<?php

use App\Enums\Category;
use App\Enums\PostStatus;
use App\Enums\ReviewStatus;
use App\Enums\Urgency;
use App\Models\Post;
use App\Models\RawPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['jember.author_hash_salt' => 'test-salt', 'services.llm.url' => 'http://llm.test/v1', 'services.llm.reasoning_effort' => 'none']);
    Http::preventStrayRequests();

    $this->video = RawPost::create(['platform' => 'tiktok', 'platform_post_id' => 'v1', 'author_handle' => 'warga', 'media_type' => 'video',
        'text' => 'Jalan depan SMP 2 Tanggul bolong parah, hubungi @warga 081234567890', 'url' => 'https://www.tiktok.com/@warga/video/1',
        'posted_at' => '2026-11-29 10:00:00', 'likes' => 120, 'views' => 12_000]);
    $this->comment = RawPost::create(['platform' => 'tiktok', 'platform_post_id' => 'c1', 'parent_post_id' => 'v1', 'media_type' => 'comment',
        'author_handle' => 'tetangga', 'text' => 'Betul sudah tiga bulan tidak diperbaiki', 'posted_at' => '2026-11-29 11:00:00']);
    $this->emoji = RawPost::create(['platform' => 'tiktok', 'platform_post_id' => 'c2', 'media_type' => 'comment', 'text' => '❤️❤️🔥']);
});

function llmReturns(array $items): void
{
    Http::fake(['llm.test/*' => Http::response(['choices' => [['message' => ['content' => json_encode(['items' => $items])]]]])]);
}

it('stores complaints with masked text and validated fields', function () {
    $this->video->update(['raw' => ['locationName' => 'dekat @warga 081234567890']]);
    llmReturns([
        ['id' => test()->video->id, 'is_complaint' => true, 'title' => 'Jalan berlubang di depan SMP 2 Tanggul',
            'summary' => 'Warga @warga melaporkan jalan berlubang. Hubungi 081234567890.', 'category' => 'jalan_jembatan',
            'urgency' => 4, 'kecamatan' => 'tanggul', 'desa' => null, 'opd' => 'Dinas PU Bina Marga dan Sumber Daya Air', 'confidence' => 0.9, 'authenticity' => 0.8],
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
        ->and($post->summary)->toBe('Warga @[pengguna] melaporkan jalan berlubang. Hubungi [nomor HP].')
        ->and($post->author_hash)->toBe(hash('sha256', 'test-salt|warga'))
        ->and($post->likes)->toBe(120)
        ->and($post->authenticity)->toBe(0.8);
    expect($post->review_status)->toBe(ReviewStatus::Approved)
        ->and($post->reviewed_by)->toBeNull()
        ->and($post->reviewed_at)->not->toBeNull()
        ->and($post->review_note)->toContain('Disetujui otomatis')
        ->and($post->issue_id)->not->toBeNull();

    expect(RawPost::where('processed', false)->count())->toBe(0);

    // The emoji comment never reaches the LLM; the video goes alone, the comment with its video as context.
    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => ! str_contains($request['messages'][1]['content'], '❤️')
        && ! str_contains($request['messages'][1]['content'], '@warga')
        && ! str_contains($request['messages'][1]['content'], '081234567890')
        && str_contains($request['messages'][1]['content'], '"konteks": "Jalan depan SMP 2 Tanggul')
        && ($request['reasoning_effort'] ?? null) === 'none');

    $this->artisan('pipeline:classify')->assertSuccessful();
    Http::assertSentCount(2);
    expect(Post::count())->toBe(1);
});

it('classifies a new raw post while leaving previously processed text alone', function () {
    $this->video->update(['processed' => true]);
    $this->comment->update(['processed' => true]);
    $new = RawPost::create(['platform' => 'threads', 'platform_post_id' => 'new-1', 'media_type' => 'text',
        'text' => 'Air bersih di Kaliwates tidak mengalir sejak kemarin.']);
    llmReturns([['id' => $new->id, 'is_complaint' => true, 'title' => 'Air bersih tidak mengalir',
        'summary' => 'Warga melaporkan air bersih di Kaliwates tidak mengalir sejak kemarin.',
        'category' => 'air_bersih', 'urgency' => 3, 'kecamatan' => 'Kaliwates', 'desa' => null,
        'opd' => null, 'confidence' => 0.8]]);

    $this->artisan('pipeline:classify')->assertSuccessful();

    expect(Post::sole()->raw_post_id)->toBe($new->id);
    Http::assertSentCount(1);
});

it('waits for a video and its comments until the video gains attention', function () {
    $this->video->update(['views' => 500, 'comments' => 2, 'shares' => 1]);

    $this->artisan('pipeline:classify')->assertSuccessful();

    expect($this->video->fresh()->processed)->toBeFalse()
        ->and($this->comment->fresh()->processed)->toBeFalse()
        ->and(Post::count())->toBe(0);
    Http::assertNothingSent();

    $this->video->update(['likes' => 500]);
    llmReturns([
        ['id' => $this->video->id, 'is_complaint' => true, 'title' => 'Jalan rusak di Tanggul',
            'summary' => 'Warga melaporkan jalan rusak.', 'category' => 'jalan_jembatan',
            'urgency' => 4, 'kecamatan' => 'Tanggul', 'desa' => null, 'opd' => null, 'confidence' => 0.9],
        ['id' => $this->comment->id, 'is_complaint' => false, 'title' => '',
            'summary' => '', 'category' => 'lainnya', 'urgency' => 1,
            'kecamatan' => null, 'desa' => null, 'opd' => null, 'confidence' => 0.8],
    ]);

    $this->artisan('pipeline:classify')->assertSuccessful();

    expect($this->video->fresh()->processed)->toBeTrue()
        ->and($this->comment->fresh()->processed)->toBeTrue()
        ->and(Post::count())->toBe(1)
        ->and(Post::sole()->review_status)->toBe(ReviewStatus::Approved);
    Http::assertSentCount(2);
});

it('does not let quiet videos consume the classification limit', function () {
    $this->video->update(['views' => 500, 'comments' => 2, 'shares' => 1]);
    $this->comment->update(['processed' => true]);
    $new = RawPost::create(['platform' => 'threads', 'platform_post_id' => 'new-2', 'media_type' => 'text',
        'text' => 'Air bersih di Kaliwates tidak mengalir sejak kemarin.']);
    llmReturns([['id' => $new->id, 'is_complaint' => true, 'title' => 'Air bersih tidak mengalir',
        'summary' => 'Air bersih di Kaliwates tidak mengalir.', 'category' => 'air_bersih',
        'urgency' => 3, 'kecamatan' => 'Kaliwates', 'desa' => null, 'opd' => null, 'confidence' => 0.8]]);

    $this->artisan('pipeline:classify', ['--limit' => 1])->assertSuccessful();

    expect(Post::sole()->raw_post_id)->toBe($new->id)
        ->and($this->video->fresh()->processed)->toBeFalse();
    Http::assertSentCount(1);
});

it('reuses a classification for identical masked text from a different author', function () {
    $this->comment->update(['processed' => true]);
    $copy = RawPost::create(['platform' => 'instagram', 'platform_post_id' => 'copy-1', 'author_handle' => 'orang_lain',
        'media_type' => 'video', 'text' => $this->video->text, 'views' => 12_000]);
    llmReturns([['id' => $this->video->id, 'is_complaint' => true, 'title' => 'Jalan berlubang di Tanggul',
        'summary' => 'Warga melaporkan jalan berlubang di Tanggul.', 'category' => 'jalan_jembatan',
        'urgency' => 4, 'kecamatan' => 'Tanggul', 'desa' => null, 'opd' => null, 'confidence' => 0.9]]);

    $this->artisan('pipeline:classify')->assertSuccessful();

    expect(Post::count())->toBe(2);
    expect(Post::where('raw_post_id', $copy->id)->sole()->author_hash)->toBe(hash('sha256', 'test-salt|orang_lain'));
    Http::assertSentCount(1);
});

it('updates a reclassified report without resetting its follow-up status', function () {
    $this->comment->update(['processed' => true]);
    $this->video->update(['text' => 'Air bersih di Tanggul mati sejak kemarin.']);
    $reviewer = User::factory()->create();
    $old = Post::factory()->create(['raw_post_id' => $this->video->id, 'title' => 'Jalan rusak',
        'category' => Category::JalanJembatan, 'status' => PostStatus::Ditangani,
        'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => 'Tinjauan lama']);
    llmReturns([['id' => $this->video->id, 'is_complaint' => true, 'title' => 'Air bersih mati di Tanggul',
        'summary' => 'Warga melaporkan air bersih tidak mengalir sejak kemarin.', 'category' => 'air_bersih',
        'urgency' => 3, 'kecamatan' => 'Tanggul', 'desa' => null, 'opd' => null, 'confidence' => 0.9]]);

    $this->artisan('pipeline:classify')->assertSuccessful();

    expect(Post::count())->toBe(1);
    expect($old->fresh()->title)->toBe('Air bersih mati di Tanggul')
        ->and($old->fresh()->category)->toBe(Category::AirBersih)
        ->and($old->fresh()->status)->toBe(PostStatus::Ditangani)
        ->and($old->fresh()->review_status)->toBe(ReviewStatus::Rejected)
        ->and($old->fresh()->reviewed_by)->toBeNull()
        ->and($old->fresh()->reviewed_at)->not->toBeNull()
        ->and($old->fresh()->review_note)->toContain('urgensi di bawah ambang');
});

it('keeps a high urgency video off the dashboard when AI confidence is low', function () {
    $this->comment->update(['processed' => true]);
    llmReturns([['id' => $this->video->id, 'is_complaint' => true, 'title' => 'Jembatan putus di Tanggul',
        'summary' => 'Jembatan putus dan warga terdampak.', 'category' => 'jalan_jembatan',
        'urgency' => 5, 'kecamatan' => 'Tanggul', 'desa' => null, 'opd' => null, 'confidence' => 0.5]]);

    $this->artisan('pipeline:classify')->assertSuccessful();

    $post = Post::sole();
    expect($post->review_status)->toBe(ReviewStatus::Rejected)
        ->and($post->review_note)->toContain('keyakinan AI di bawah ambang')
        ->and(Post::approved()->count())->toBe(0);
});

it('removes a previous report when edited text is no longer a complaint', function () {
    $this->comment->update(['processed' => true]);
    Post::factory()->create(['raw_post_id' => $this->video->id]);
    llmReturns([['id' => $this->video->id, 'is_complaint' => false, 'title' => '', 'summary' => '',
        'category' => 'lainnya', 'urgency' => 1, 'kecamatan' => null, 'desa' => null,
        'opd' => null, 'confidence' => 0.9]]);

    $this->artisan('pipeline:classify')->assertSuccessful();

    expect(Post::count())->toBe(0)
        ->and($this->video->fresh()->processed)->toBeTrue();
});

it('falls back on values outside the allowed lists', function () {
    llmReturns([['id' => test()->video->id, 'is_complaint' => true, 'title' => 'Jalan rusak', 'category' => 'bukan_kategori',
        'urgency' => 9, 'kecamatan' => 'Darungan', 'desa' => 'Darungan', 'opd' => 'Dinas Karangan', 'confidence' => 7, 'authenticity' => -1]]);

    $this->artisan('pipeline:classify', ['--limit' => 1])->assertSuccessful();

    $post = Post::sole();
    expect($post->category)->toBe(Category::Lainnya)
        ->and($post->urgency)->toBe(Urgency::Sedang)
        ->and($post->kecamatan)->toBeNull()
        ->and($post->desa)->toBeNull()
        ->and($post->location_precision)->toBeNull()
        ->and($post->opd)->toBeNull()
        ->and($post->confidence)->toBeNull()
        ->and($post->authenticity)->toBeNull()
        ->and($post->review_status)->toBe(ReviewStatus::Rejected);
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

it('keeps text pending when the LLM returns an invalid complaint flag', function () {
    $this->comment->update(['processed' => true]);
    Post::factory()->create(['raw_post_id' => $this->video->id]);
    llmReturns([['id' => $this->video->id, 'is_complaint' => 'false']]);

    $this->artisan('pipeline:classify')->assertSuccessful();

    expect($this->video->fresh()->processed)->toBeFalse()
        ->and(Post::count())->toBe(1);
});

it('refuses to run without a hash salt', function () {
    config(['jember.author_hash_salt' => null]);

    $this->artisan('pipeline:classify')->assertFailed();
    Http::assertNothingSent();
});

it('skips posts whose letters only come from masked PII placeholders', function () {
    $this->video->update(['processed' => true]);
    $this->comment->update(['processed' => true]);
    $mentionOnly = RawPost::create(['platform' => 'threads', 'platform_post_id' => 'm1', 'media_type' => 'text',
        'text' => '@user1 @user2 081234567890']);

    $this->artisan('pipeline:classify')->assertSuccessful();

    expect($mentionOnly->fresh()->processed)->toBeTrue()
        ->and(Post::count())->toBe(0);
    Http::assertNothingSent();
});
