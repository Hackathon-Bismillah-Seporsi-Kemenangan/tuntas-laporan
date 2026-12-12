<?php

use App\Enums\Category;
use App\Enums\ReviewStatus;
use App\Enums\Urgency;
use App\Models\Post;
use App\Models\RawPost;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('applies system decisions to existing pending videos and leaves text reports for staff', function () {
    $urgentRaw = RawPost::create(['platform' => 'tiktok', 'platform_post_id' => 'urgent-video',
        'media_type' => 'video', 'views' => 12_000]);
    $ordinaryRaw = RawPost::create(['platform' => 'tiktok', 'platform_post_id' => 'ordinary-video',
        'media_type' => 'video', 'views' => 12_000]);
    $urgent = Post::factory()->create(['raw_post_id' => $urgentRaw->id,
        'review_status' => ReviewStatus::Pending, 'urgency' => Urgency::Tinggi,
        'confidence' => 0.9, 'category' => Category::AirBersih, 'kecamatan' => 'Tanggul']);
    $ordinary = Post::factory()->create(['raw_post_id' => $ordinaryRaw->id,
        'review_status' => ReviewStatus::Pending, 'urgency' => Urgency::Rendah, 'confidence' => 0.9]);
    $text = Post::factory()->create(['review_status' => ReviewStatus::Pending]);

    $this->artisan('pipeline:decide-videos')
        ->expectsOutputToContain('System video decisions: 1 approved, 1 rejected.')
        ->assertSuccessful();

    expect($urgent->fresh()->review_status)->toBe(ReviewStatus::Approved)
        ->and($urgent->fresh()->reviewed_by)->toBeNull()
        ->and($urgent->fresh()->reviewed_at)->not->toBeNull()
        ->and($urgent->fresh()->issue_id)->not->toBeNull()
        ->and($ordinary->fresh()->review_status)->toBe(ReviewStatus::Rejected)
        ->and($ordinary->fresh()->review_note)->toContain('urgensi di bawah ambang')
        ->and($text->fresh()->review_status)->toBe(ReviewStatus::Pending);
});

it('approves a rejected video once public attention is far above the trending threshold', function () {
    $raw = RawPost::create(['platform' => 'tiktok', 'platform_post_id' => 'viral-video', 'media_type' => 'video', 'views' => 12_000]);
    $post = Post::factory()->create(['raw_post_id' => $raw->id, 'review_status' => ReviewStatus::Pending,
        'urgency' => Urgency::Sedang, 'confidence' => 0.9, 'category' => Category::AirBersih, 'kecamatan' => 'Tanggul']);

    $this->artisan('pipeline:decide-videos')->assertSuccessful();
    expect($post->fresh()->review_status)->toBe(ReviewStatus::Rejected);

    // A later crawl sees the video reach 3x the TikTok views threshold.
    $raw->update(['views' => 30_000]);
    $this->artisan('pipeline:decide-videos')
        ->expectsOutputToContain('System video decisions: 1 approved, 0 rejected.')
        ->assertSuccessful();

    expect($post->fresh()->review_status)->toBe(ReviewStatus::Approved)
        ->and($post->fresh()->review_note)->toContain('perhatian publik sangat tinggi')
        ->and($post->fresh()->reviewed_by)->toBeNull()
        ->and($post->fresh()->issue_id)->not->toBeNull();
});

it('keeps rejected videos rejected when attention is not viral, urgency is too low, or AI is unsure', function () {
    $video = fn (string $id, int $views) => RawPost::create(['platform' => 'tiktok', 'platform_post_id' => $id,
        'media_type' => 'video', 'views' => $views])->id;
    $rejected = ['review_status' => ReviewStatus::Rejected, 'review_note' => 'Tidak ditampilkan otomatis: urgensi di bawah ambang.'];
    $notViral = Post::factory()->create([...$rejected, 'raw_post_id' => $video('almost', 29_999), 'urgency' => Urgency::Sedang, 'confidence' => 0.9]);
    $lowUrgency = Post::factory()->create([...$rejected, 'raw_post_id' => $video('minor', 50_000), 'urgency' => Urgency::Rendah, 'confidence' => 0.9]);
    $unsure = Post::factory()->create([...$rejected, 'raw_post_id' => $video('unsure', 50_000), 'urgency' => Urgency::Sedang, 'confidence' => 0.5]);

    $this->artisan('pipeline:decide-videos')
        ->expectsOutputToContain('System video decisions: 0 approved, 2 rejected.')
        ->assertSuccessful();

    expect($notViral->fresh()->review_status)->toBe(ReviewStatus::Rejected)
        ->and($notViral->fresh()->reviewed_at)->toBeNull()
        ->and($lowUrgency->fresh()->review_status)->toBe(ReviewStatus::Rejected)
        ->and($lowUrgency->fresh()->review_note)->toContain('urgensi di bawah ambang')
        ->and($lowUrgency->fresh()->reviewed_at)->toBeNull()
        ->and($unsure->fresh()->review_status)->toBe(ReviewStatus::Rejected)
        ->and($unsure->fresh()->review_note)->toContain('keyakinan AI di bawah ambang');
});
