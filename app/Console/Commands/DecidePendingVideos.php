<?php

namespace App\Console\Commands;

use App\Enums\ReviewStatus;
use App\Models\Post;
use App\Services\VideoDecision;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('pipeline:decide-videos')]
#[Description('Apply system decisions to pending video complaints, and re-check rejected videos whose attention went viral')]
class DecidePendingVideos extends Command
{
    public function handle(VideoDecision $decision): int
    {
        $counts = ['approved' => 0, 'rejected' => 0];

        Post::whereIn('review_status', [ReviewStatus::Pending, ReviewStatus::Rejected])
            ->whereHas('rawPost', fn ($query) => $query->where('media_type', 'video'))
            ->with('rawPost')
            ->lazyById(100)
            ->each(function (Post $post) use ($decision, &$counts) {
                // Crawls refresh view and like counts; a rejected video is only worth another look once it went viral.
                if ($post->review_status === ReviewStatus::Rejected && ! $decision->viral($post->rawPost)) {
                    return;
                }

                $status = $decision->decide($post, $post->rawPost);
                $counts[$status->value]++;
            });

        if ($counts['approved'] > 0) {
            $this->call('pipeline:cluster');
        }

        $this->info("System video decisions: {$counts['approved']} approved, {$counts['rejected']} rejected.");

        return self::SUCCESS;
    }
}
