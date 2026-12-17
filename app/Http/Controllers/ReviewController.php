<?php

namespace App\Http\Controllers;

use App\Enums\Category;
use App\Enums\ReviewStatus;
use App\Enums\Urgency;
use App\Models\Post;
use App\Services\Privacy;
use App\Services\VideoTrend;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReviewController extends Controller
{
    public function index(Request $request, VideoTrend $trend): View
    {
        $filters = $request->validate(['status' => ['nullable', Rule::enum(ReviewStatus::class)]]);
        $status = ReviewStatus::from($filters['status'] ?? ReviewStatus::Pending->value);

        return view('review.index', [
            'posts' => Post::where('review_status', $status)
                ->with(['reviewer:id,name', 'rawPost:id,media_type,views,likes,comments,shares,crawled_at,url'])
                ->withExists(['rawPost as trending_video' => fn (Builder $query) => $trend->constrainRawVideoQuery($query)])
                ->orderByDesc('trending_video')
                ->orderByDesc('urgency')
                ->orderByDesc('posted_at')
                ->orderByDesc('id')
                ->paginate(10)
                ->withQueryString(),
            'status' => $status,
            'pendingCount' => Post::where('review_status', ReviewStatus::Pending)->count(),
        ]);
    }

    public function update(Request $request, Post $post): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in([ReviewStatus::Approved->value, ReviewStatus::Rejected->value])],
            'title' => ['sometimes', 'required', 'string', 'max:150'],
            'summary' => ['sometimes', 'nullable', 'string', 'max:500'],
            'category' => ['sometimes', Rule::enum(Category::class)],
            'urgency' => ['sometimes', Rule::enum(Urgency::class)],
            'kecamatan' => ['sometimes', 'nullable', Rule::in(array_keys(config('jember.kecamatan')))],
            'opd' => ['sometimes', 'nullable', Rule::in(config('jember.opd'))],
            'note' => ['nullable', 'string', 'max:1000', 'required_if:decision,rejected'],
        ]);

        DB::transaction(function () use ($post, $validated, $request) {
            $candidate = Post::lockForUpdate()->findOrFail($post->id);
            abort_unless($candidate->review_status === ReviewStatus::Pending, 404);
            abort_if($candidate->rawPost?->media_type === 'video', 403);

            $changes = [];
            if ($validated['decision'] === ReviewStatus::Approved->value) {
                $changes = Arr::only($validated, ['title', 'summary', 'category', 'urgency', 'kecamatan', 'opd']);
                foreach (['title', 'summary'] as $field) {
                    if (isset($changes[$field])) {
                        $changes[$field] = Privacy::mask($changes[$field]);
                    }
                }
                if (array_key_exists('kecamatan', $changes) && $changes['kecamatan'] !== $candidate->kecamatan) {
                    $changes['desa'] = null;
                    // The old point belongs to the old kecamatan.
                    $changes['latitude'] = null;
                    $changes['longitude'] = null;
                    $changes['location_precision'] = $changes['kecamatan'] ? 'kecamatan' : null;
                }
            }

            $candidate->update([
                ...$changes,
                'issue_id' => null,
                'review_status' => $validated['decision'],
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => filled($validated['note'] ?? null) ? Privacy::mask($validated['note']) : null,
            ]);
        });

        if ($validated['decision'] === ReviewStatus::Approved->value) {
            Artisan::call('pipeline:cluster');
        }

        return redirect()->route('review.index');
    }

    /**
     * Send a staff decision back to the queue so it can be decided again. Videos stay with the system decision.
     */
    public function reopen(Post $post): RedirectResponse
    {
        DB::transaction(function () use ($post) {
            $candidate = Post::lockForUpdate()->findOrFail($post->id);
            abort_if($candidate->review_status === ReviewStatus::Pending, 404);
            abort_if($candidate->rawPost?->media_type === 'video', 403);

            // Leaving the approved set is enough to drop it from the dashboard and its issue counts.
            $candidate->update(['review_status' => ReviewStatus::Pending, 'issue_id' => null,
                'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null]);
        });

        return redirect()->route('review.index');
    }

    /**
     * Original social media post for any review status, so staff can check the video or photo before deciding.
     */
    public function source(Post $post): RedirectResponse
    {
        abort_unless($post->rawPost?->url, 404);

        return redirect()->away($post->rawPost->url);
    }
}
