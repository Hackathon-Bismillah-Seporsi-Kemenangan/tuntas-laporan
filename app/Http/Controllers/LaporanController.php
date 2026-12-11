<?php

namespace App\Http\Controllers;

use App\Enums\Category;
use App\Enums\PostStatus;
use App\Enums\ReviewStatus;
use App\Enums\Urgency;
use App\Models\Post;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LaporanController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            ...self::filterRules(),
            'urut' => ['nullable', Rule::in(['mendesak', 'terbaru'])],
            'laporan' => ['nullable', 'integer'],
        ]);

        $query = Post::approved()->applyFilters($filters);

        $posts = (clone $query)
            ->when(($filters['urut'] ?? 'mendesak') === 'mendesak', fn ($q) => $q->orderByDesc('urgency'))
            ->orderByDesc('posted_at')
            ->paginate(20)
            ->withQueryString();

        $markers = Post::kecamatanMarkers($query);

        $selected = isset($filters['laporan']) ? Post::approved()->with('rawPost:id,url')->find($filters['laporan']) : null;

        return view('laporan.index', [
            'posts' => $posts,
            'markers' => $markers,
            'selected' => $selected,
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
