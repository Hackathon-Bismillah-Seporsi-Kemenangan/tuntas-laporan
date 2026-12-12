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

        // Many citizens engaging with a video is evidence of its own, so a viral video needs a lower AI urgency.
        $viral = $this->viral($raw);
        $minUrgency = config($viral ? 'jember.video_auto_approval.viral_min_urgency' : 'jember.video_auto_approval.min_urgency');

        if ($post->urgency->value < $minUrgency) {
            $reasons[] = 'urgensi di bawah ambang';
        }

        if ($post->confidence === null || $post->confidence < config('jember.video_auto_approval.min_confidence')) {
            $reasons[] = 'keyakinan AI di bawah ambang';
        }

        $status = $reasons === [] ? ReviewStatus::Approved : ReviewStatus::Rejected;
        $note = match (true) {
            $status === ReviewStatus::Rejected => 'Tidak ditampilkan otomatis: '.implode('; ', $reasons).'.',
            $post->urgency->value < config('jember.video_auto_approval.min_urgency') => 'Disetujui otomatis: perhatian publik sangat tinggi, walau urgensi menurut AI di bawah ambang.',
            default => 'Disetujui otomatis: video ramai, keluhan mendesak, dan keyakinan AI cukup.',
        };

        // Re-checks on every Perbarui; keep the original decision time when nothing changed.
        if ($post->review_status === $status && $post->review_note === $note) {
            return $status;
        }

        $post->update([
            'review_status' => $status,
            'reviewed_by' => null,
            'reviewed_at' => now(),
            'review_note' => $note,
            'issue_id' => null,
        ]);

        return $status;
    }

    /**
     * Attention far above the trending threshold, at viral_multiplier times every threshold.
     */
    public function viral(RawPost $raw): bool
    {
        return $this->trend->qualifies($raw->platform, $raw->views, $raw->comments, $raw->shares, $raw->likes,
            (float) config('jember.video_auto_approval.viral_multiplier'));
    }
}
