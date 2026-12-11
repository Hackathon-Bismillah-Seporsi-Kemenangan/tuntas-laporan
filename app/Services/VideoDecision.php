<?php

namespace App\Services;

use App\Enums\ReviewStatus;
use App\Models\Post;
use App\Models\RawPost;

/**
 * System publication decision for videos already classified as complaints.
 */
class VideoDecision
{
    public function __construct(private VideoTrend $trend) {}

    public function decide(Post $post, RawPost $raw): ReviewStatus
    {
        $reasons = [];

        if (! $this->trend->qualifies($raw->platform, $raw->views, $raw->comments, $raw->shares, $raw->likes)) {
            $reasons[] = 'perhatian publik belum cukup';
        }

        if ($post->urgency->value < config('jember.video_auto_approval.min_urgency')) {
            $reasons[] = 'urgensi di bawah ambang';
        }

        if ($post->confidence === null || $post->confidence < config('jember.video_auto_approval.min_confidence')) {
            $reasons[] = 'keyakinan AI di bawah ambang';
        }

        $status = $reasons === [] ? ReviewStatus::Approved : ReviewStatus::Rejected;
        $post->update([
            'review_status' => $status,
            'reviewed_by' => null,
            'reviewed_at' => now(),
            'review_note' => $status === ReviewStatus::Approved
                ? 'Disetujui otomatis: video ramai, keluhan mendesak, dan keyakinan AI cukup.'
                : 'Tidak ditampilkan otomatis: '.implode('; ', $reasons).'.',
            'issue_id' => null,
        ]);

        return $status;
    }
}
