<?php

namespace App\Console\Commands;

use App\Enums\Category;
use App\Enums\PostStatus;
use App\Models\Issue;
use App\Models\Post;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('pipeline:cluster')]
#[Description('Group located reports into issues by category and kecamatan')]
class ClusterPosts extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        // shortcut: groups by category + kecamatan only; similar reports in different words are not merged by meaning. Upgrade to embeddings when one kecamatan has several distinct problems of one category.
        $posts = Post::approved()->whereNull('issue_id')
            ->whereNotNull('kecamatan')
            ->where('category', '!=', Category::Lainnya)
            ->orderBy('posted_at')
            ->get();

        $created = 0;

        foreach ($posts->groupBy(fn (Post $post) => $post->category->value.'|'.$post->kecamatan) as $group) {
            $first = $group->first();
            // A finished issue stays closed; new reports open a new one.
            $issue = Issue::where('category', $first->category)
                ->where('kecamatan', $first->kecamatan)
                ->where('status', '!=', PostStatus::Selesai)
                ->first();

            if (! $issue) {
                $issue = Issue::create([
                    'title' => $first->category->label().' di '.$first->kecamatan,
                    'category' => $first->category,
                    'kecamatan' => $first->kecamatan,
                    'opd' => $group->pluck('opd')->filter()->countBy()->sortDesc()->keys()->first(),
                ]);
                $created++;
            }

            Post::whereKey($group->modelKeys())->update(['issue_id' => $issue->id]);
            $issue->touch();
        }

        $this->info("Grouped {$posts->count()} reports, {$created} new issues.");

        return self::SUCCESS;
    }
}
