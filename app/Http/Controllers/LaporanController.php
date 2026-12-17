<?php

namespace App\Http\Controllers;

use App\Enums\Category;
use App\Enums\PostStatus;
use App\Enums\ReviewStatus;
use App\Enums\Urgency;
use App\Models\CitizenReport;
use App\Models\Post;
use App\Services\VideoTrend;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LaporanController extends Controller
{
    public function index(Request $request, VideoTrend $trend): View
    {
        $filters = $request->validate([
            ...self::filterRules(),
            'urut' => ['nullable', Rule::in(['ramai', 'mendesak', 'terbaru'])],
            'laporan' => ['nullable', 'integer'],
        ]);

        $query = Post::approved()->applyFilters($filters);

        $sort = $filters['urut'] ?? 'ramai';
        $posts = (clone $query)
            ->with('rawPost:id,views,likes,comments,shares')
            ->withExists(['rawPost as trending_video' => fn (Builder $q) => $trend->constrainRawVideoQuery($q)])
            ->when($sort === 'ramai', fn (Builder $q) => $q->tap($trend->orderByAttention(...))->orderByDesc('urgency'))
            ->when($sort === 'mendesak', fn (Builder $q) => $q->orderByDesc('urgency')->tap($trend->orderByAttention(...)))
            ->orderByDesc('posted_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $markers = Post::kecamatanMarkers($query);

        $selected = isset($filters['laporan']) ? Post::approved()->with('rawPost:id,url,views,likes,comments,shares')->find($filters['laporan']) : null;

        return view('laporan.index', [
            'posts' => $posts,
            'markers' => $markers,
            'points' => Post::mapPoints($query),
            'complaints' => CitizenReport::mapPoints($filters),
            'selected' => $selected,
            // Where the map focuses for the open report: its own point (zoomed in close) or its kecamatan center.
            'selectedPoint' => $selected?->kecamatan ? [
                'latlng' => $selected->latitude !== null ? [(float) $selected->latitude, (float) $selected->longitude] : config('jember.kecamatan')[$selected->kecamatan],
                'kecamatan' => $selected->kecamatan,
                'exact' => $selected->latitude !== null,
            ] : null,
            'withoutLocation' => (clone $query)->whereNull('kecamatan')->count(),
            'lastUpdated' => Post::approved()->max('updated_at'),
            'filters' => $filters,
        ]);
    }

    /**
     * Query string filters shared by the Laporan and Peta pages.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function filterRules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'kategori' => ['nullable', Rule::enum(Category::class)],
            'kecamatan' => ['nullable', Rule::in(array_keys(config('jember.kecamatan')))],
            'urgensi' => ['nullable', Rule::enum(Urgency::class)],
            'platform' => ['nullable', Rule::in(array_keys(config('jember.platforms')))],
            'status' => ['nullable', Rule::enum(PostStatus::class)],
            'hari' => ['nullable', Rule::in([0, 1, 7, 30])],
        ];
    }

    public function updateStatus(Request $request, Post $post): RedirectResponse
    {
        abort_unless($post->review_status === ReviewStatus::Approved, 404);
        $validated = $request->validate(['status' => ['required', Rule::enum(PostStatus::class)]]);

        $post->update($validated);

        return back();
    }

    /**
     * Open the original post. The URL contains the author's handle, so it is only resolved on demand.
     */
    public function source(Post $post): RedirectResponse
    {
        abort_unless($post->review_status === ReviewStatus::Approved, 404);
        abort_unless($post->rawPost?->url, 404);

        return redirect()->away($post->rawPost->url);
    }
}
