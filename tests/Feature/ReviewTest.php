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
