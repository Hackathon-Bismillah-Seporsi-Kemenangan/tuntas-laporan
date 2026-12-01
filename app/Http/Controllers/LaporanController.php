<?php

namespace App\Http\Controllers;

use App\Enums\Category;
use App\Enums\PostStatus;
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
            'q' => ['nullable', 'string', 'max:100'],
            'kategori' => ['nullable', Rule::enum(Category::class)],
            'kecamatan' => ['nullable', Rule::in(array_keys(config('jember.kecamatan')))],
            'urgensi' => ['nullable', Rule::enum(Urgency::class)],
            'platform' => ['nullable', Rule::in(array_keys(config('jember.platforms')))],
            'status' => ['nullable', Rule::enum(PostStatus::class)],
            'hari' => ['nullable', Rule::in([0, 1, 7, 30])],
            'urut' => ['nullable', Rule::in(['mendesak', 'terbaru'])],
            'laporan' => ['nullable', 'integer'],
        ]);

        $query = Post::applyFilters($filters);

        $posts = (clone $query)
            ->when(($filters['urut'] ?? 'mendesak') === 'mendesak', fn ($q) => $q->orderByDesc('urgency'))
            ->orderByDesc('posted_at')
            ->paginate(20)
            ->withQueryString();

        $coordinates = config('jember.kecamatan');
        $markers = (clone $query)
            ->whereNotNull('kecamatan')
            ->selectRaw('kecamatan, count(*) as total, max(urgency) as max_urgency')
            ->groupBy('kecamatan')
            ->get()
            ->map(fn (Post $row) => [
                'kecamatan' => $row->kecamatan,
                'total' => $row->total,
                'color' => Urgency::from((int) $row->max_urgency)->hex(),
                'latlng' => $coordinates[$row->kecamatan],
            ]);

        $selected = isset($filters['laporan']) ? Post::with('rawPost:id,url')->find($filters['laporan']) : null;

        return view('laporan.index', [
            'posts' => $posts,
            'markers' => $markers,
            'selected' => $selected,
            'withoutLocation' => (clone $query)->whereNull('kecamatan')->count(),
            'lastUpdated' => Post::max('updated_at'),
            'filters' => $filters,
        ]);
    }

    public function updateStatus(Request $request, Post $post): RedirectResponse
    {
        $validated = $request->validate(['status' => ['required', Rule::enum(PostStatus::class)]]);

        $post->update($validated);

        return back();
    }

    /**
     * Open the original post. The URL contains the author's handle, so it is only resolved on demand.
     */
    public function source(Post $post): RedirectResponse
    {
        abort_unless($post->rawPost?->url, 404);

        return redirect()->away($post->rawPost->url);
    }
}
