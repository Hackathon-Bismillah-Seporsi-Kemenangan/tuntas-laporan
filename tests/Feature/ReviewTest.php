<?php

use App\Enums\Category;
use App\Enums\ReviewStatus;
use App\Enums\Urgency;
use App\Models\Issue;
use App\Models\Post;
use App\Models\RawPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

it('requires login for the review queue and decisions', function () {
    $post = Post::factory()->create(['review_status' => ReviewStatus::Pending]);
    auth()->logout();

    $this->get('/tinjauan')->assertRedirect('/login');
    $this->patch(route('review.update', $post), ['decision' => 'approved'])->assertRedirect('/login');
});

it('keeps pending reports out of every dashboard view and issue grouping', function () {
    $pending = Post::factory()->create(['title' => 'Laporan yang belum disetujui', 'review_status' => ReviewStatus::Pending,
        'category' => Category::JalanJembatan, 'kecamatan' => 'Ambulu', 'posted_at' => now()]);
    Post::factory()->create(['title' => 'Laporan yang sudah disetujui', 'review_status' => ReviewStatus::Approved,
        'category' => Category::BanjirBencana, 'kecamatan' => 'Semboro', 'posted_at' => now()]);

    $this->artisan('pipeline:cluster')->assertSuccessful();

    expect($pending->fresh()->issue_id)->toBeNull()
        ->and(Issue::count())->toBe(1);
    foreach (['/ringkasan', '/laporan', '/peta', '/isu', "/laporan?laporan={$pending->id}"] as $url) {
        $this->get($url)->assertOk()->assertDontSee('Laporan yang belum disetujui');
    }
    $this->get('/laporan')->assertSee('Laporan yang sudah disetujui');
});

it('shows a private review queue ordered by urgency without exposing author identity', function () {
    $raw = RawPost::create(['platform' => 'threads', 'platform_post_id' => 'one', 'author_handle' => 'warga_rahasia']);
    Post::factory()->create(['raw_post_id' => $raw->id, 'title' => 'Air mati', 'text_masked' => 'Air mati di Ambulu',
        'summary' => 'Warga melaporkan air mati.', 'urgency' => Urgency::Rendah,
        'review_status' => ReviewStatus::Pending]);
    Post::factory()->create(['title' => 'Jembatan putus', 'urgency' => Urgency::Darurat,
        'review_status' => ReviewStatus::Pending]);

    $this->get('/tinjauan')->assertOk()
        ->assertSeeInOrder(['Jembatan putus', 'Air mati'])
        ->assertSee('Warga melaporkan air mati.')
        ->assertDontSee('warga_rahasia');
});

it('shows video attention counts to help staff review a candidate', function () {
    $raw = RawPost::create(['platform' => 'tiktok', 'platform_post_id' => 'video-1',
        'author_handle' => 'warga_rahasia', 'media_type' => 'video',
        'views' => 12_000, 'likes' => 500, 'comments' => 25, 'shares' => 31]);
    Post::factory()->create(['raw_post_id' => $raw->id, 'review_status' => ReviewStatus::Pending]);

    $this->get('/tinjauan')->assertOk()
        ->assertSee('12.000 tayangan · 500 suka · 25 komentar · 31 dibagikan')
        ->assertDontSee('warga_rahasia');
});

it('links staff to the original post for any review status without exposing the url', function () {
    $raw = RawPost::create(['platform' => 'tiktok', 'platform_post_id' => 'video-2', 'media_type' => 'video',
        'url' => 'https://www.tiktok.com/@warga_rahasia/video/2']);
    $post = Post::factory()->create(['raw_post_id' => $raw->id, 'platform' => 'tiktok', 'review_status' => ReviewStatus::Pending]);

    $this->get('/tinjauan')->assertOk()
        ->assertSee(route('review.source', $post))
        ->assertSee('Tonton video asli di TikTok')
        ->assertDontSee('warga_rahasia');

    $post->update(['review_status' => ReviewStatus::Rejected]);
    $this->get(route('review.source', $post))->assertRedirect('https://www.tiktok.com/@warga_rahasia/video/2');
    $this->get(route('review.source', Post::factory()->create()))->assertNotFound();

    auth()->logout();
    $this->get(route('review.source', $post))->assertRedirect('/login');
});

it('reserves video publication decisions for the system', function () {
    $raw = RawPost::create(['platform' => 'tiktok', 'platform_post_id' => 'quiet-video',
        'media_type' => 'video', 'views' => 500, 'comments' => 2, 'shares' => 1]);
    $post = Post::factory()->create(['raw_post_id' => $raw->id, 'review_status' => ReviewStatus::Pending,
        'kecamatan' => null, 'location_precision' => null]);

    $this->get('/tinjauan')->assertOk()
        ->assertSee('Menunggu keputusan otomatis.')
        ->assertDontSee(route('review.update', $post));
    $this->patch(route('review.update', $post), ['decision' => 'approved'])->assertForbidden();
    expect($post->fresh()->review_status)->toBe(ReviewStatus::Pending);

    $raw->update(['likes' => 500]);
    $this->patch(route('review.update', $post), ['decision' => 'approved'])->assertForbidden();
    $this->patch(route('review.update', $post), ['decision' => 'rejected', 'note' => 'Tidak cocok'])->assertForbidden();
    expect($post->fresh()->review_status)->toBe(ReviewStatus::Pending);
});

it('places widely discussed video candidates above ordinary reports in the review queue', function () {
    Post::factory()->create(['title' => 'Laporan biasa mendesak', 'urgency' => Urgency::Darurat,
        'review_status' => ReviewStatus::Pending, 'posted_at' => now()]);
    $raw = RawPost::create(['platform' => 'tiktok', 'platform_post_id' => 'liked-video',
        'media_type' => 'video', 'views' => 100, 'likes' => 500, 'comments' => 2, 'shares' => 1]);
    Post::factory()->create(['raw_post_id' => $raw->id, 'title' => 'Video banyak disukai',
        'urgency' => Urgency::Rendah, 'review_status' => ReviewStatus::Pending, 'posted_at' => now()->subDay()]);

    $this->get('/tinjauan')->assertOk()
        ->assertSeeInOrder(['Video banyak disukai', 'Laporan biasa mendesak'])
        ->assertSee('Video ramai dibahas');
});

it('approves a corrected report, records the reviewer, and publishes it to the dashboard', function () {
    $post = Post::factory()->create(['title' => 'Air mati', 'review_status' => ReviewStatus::Pending,
        'category' => Category::Lainnya, 'kecamatan' => null, 'location_precision' => null,
        'posted_at' => now()]);

    $this->patch(route('review.update', $post), [
        'decision' => 'approved', 'category' => Category::AirBersih->value, 'urgency' => 4,
        'kecamatan' => 'Ambulu', 'opd' => 'Perumda Air Minum Tirta Pandalungan',
        'summary' => 'Air mati di Ambulu, hubungi @warga 081234567890.',
        'note' => 'Sudah diverifikasi untuk ditampilkan.',
    ])->assertRedirect(route('review.index'));

    $post->refresh();
    expect($post->review_status)->toBe(ReviewStatus::Approved)
        ->and($post->category)->toBe(Category::AirBersih)
        ->and($post->kecamatan)->toBe('Ambulu')
        ->and($post->location_precision)->toBe('kecamatan')
        ->and($post->summary)->toBe('Air mati di Ambulu, hubungi @[pengguna] [nomor HP].')
        ->and($post->reviewed_by)->toBe($this->user->id)
        ->and($post->reviewed_at)->not->toBeNull()
        ->and($post->review_note)->toBe('Sudah diverifikasi untuk ditampilkan.')
        ->and($post->issue_id)->not->toBeNull();
    $this->get('/laporan')->assertSee('Air mati');
});

it('rejects a candidate and keeps its report and source hidden', function () {
    $raw = RawPost::create(['platform' => 'threads', 'platform_post_id' => 'one',
        'url' => 'https://www.threads.net/@warga/post/one']);
    $post = Post::factory()->create(['raw_post_id' => $raw->id, 'title' => 'Bukan keluhan',
        'review_status' => ReviewStatus::Pending]);

    $this->patch(route('review.update', $post), ['decision' => 'rejected'])->assertSessionHasErrors('note');
    expect($post->fresh()->review_status)->toBe(ReviewStatus::Pending);

    $this->patch(route('review.update', $post), ['decision' => 'rejected', 'note' => 'Promosi, bukan masalah warga.'])
        ->assertRedirect(route('review.index'));

    expect($post->fresh()->review_status)->toBe(ReviewStatus::Rejected);
    $this->patch(route('review.update', $post), ['decision' => 'approved'])->assertNotFound();
    $this->get('/laporan')->assertDontSee('Bukan keluhan');
    $this->get(route('laporan.source', $post))->assertNotFound();
    $this->patch(route('laporan.status', $post), ['status' => 'ditangani'])->assertNotFound();
});

it('rejects invalid review corrections without publishing the report', function () {
    $post = Post::factory()->create(['review_status' => ReviewStatus::Pending]);

    $this->patch(route('review.update', $post), [
        'decision' => 'approved', 'category' => 'kategori_baru', 'kecamatan' => 'Kota Lain',
    ])->assertSessionHasErrors(['category', 'kecamatan']);

    expect($post->fresh()->review_status)->toBe(ReviewStatus::Pending);
});

it('lets staff reopen an approved report, which leaves the dashboard until decided again', function () {
    $issue = Issue::create(['title' => 'Air Bersih di Ambulu', 'category' => Category::AirBersih, 'kecamatan' => 'Ambulu']);
    $post = Post::factory()->create(['title' => 'Air mati salah disetujui', 'review_status' => ReviewStatus::Approved,
        'issue_id' => $issue->id, 'reviewed_by' => $this->user->id, 'reviewed_at' => now(), 'posted_at' => now()]);

    $this->get('/tinjauan?status=approved')->assertSee(route('review.reopen', $post));
    $this->patch(route('review.reopen', $post))->assertRedirect(route('review.index'));

    expect($post->fresh())
        ->review_status->toBe(ReviewStatus::Pending)
        ->issue_id->toBeNull()
        ->reviewed_by->toBeNull()
        ->reviewed_at->toBeNull();
    $this->get('/laporan')->assertDontSee('Air mati salah disetujui');
    $this->get('/tinjauan')->assertSee('Air mati salah disetujui');
});

it('lets staff reopen a rejected report', function () {
    $post = Post::factory()->create(['review_status' => ReviewStatus::Rejected, 'review_note' => 'Bukan keluhan']);

    $this->patch(route('review.reopen', $post))->assertRedirect(route('review.index'));

    expect($post->fresh())->review_status->toBe(ReviewStatus::Pending)->review_note->toBeNull();
});

it('keeps video decisions with the system and ignores reopening a pending report', function () {
    $raw = RawPost::create(['platform' => 'tiktok', 'platform_post_id' => 'decided-video', 'media_type' => 'video']);
    $video = Post::factory()->create(['raw_post_id' => $raw->id, 'review_status' => ReviewStatus::Rejected]);
    $pending = Post::factory()->create(['review_status' => ReviewStatus::Pending]);

    $this->get('/tinjauan?status=rejected')->assertDontSee(route('review.reopen', $video));
    $this->patch(route('review.reopen', $video))->assertForbidden();
    $this->patch(route('review.reopen', $pending))->assertNotFound();

    auth()->logout();
    $this->patch(route('review.reopen', $video))->assertRedirect('/login');
    expect($video->fresh()->review_status)->toBe(ReviewStatus::Rejected);
});
