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
