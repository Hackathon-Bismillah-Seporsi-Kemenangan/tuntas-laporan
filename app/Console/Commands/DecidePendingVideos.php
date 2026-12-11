<?php

namespace App\Console\Commands;

use App\Enums\ReviewStatus;
use App\Models\Post;
use App\Services\VideoDecision;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('pipeline:decide-videos')]
#[Description('Apply system decisions to video complaints already awaiting review')]
class DecidePendingVideos extends Command
{
    public function handle(VideoDecision $decision): int
    {
        $counts = ['approved' => 0, 'rejected' => 0];

        Post::where('review_status', ReviewStatus::Pending)
            ->whereHas('rawPost', fn ($query) => $query->where('media_type', 'video'))
            ->with('rawPost')
            ->lazyById(100)
            ->each(function (Post $post) use ($decision, &$counts) {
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
