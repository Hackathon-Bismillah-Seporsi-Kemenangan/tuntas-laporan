<?php

namespace App\Http\Controllers;

use App\Enums\PostStatus;
use App\Models\Issue;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RingkasanController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['hari' => ['nullable', Rule::in([7, 30])]]);
        $days = (int) ($filters['hari'] ?? 7);
        $since = now()->subDays($days - 1)->startOfDay();
        $posts = Post::approved()->where('posted_at', '>=', $since);

        $issues = Issue::withStats($days)->where('status', '!=', PostStatus::Selesai)->get();

        // Daily counts in Jember time, including days without reports.
        $perDay = (clone $posts)->pluck('posted_at')->countBy(fn ($at) => Carbon::parse($at)->timezone('Asia/Jakarta')->toDateString());
        $volume = collect(range($days - 1, 0))->mapWithKeys(function (int $daysAgo) use ($perDay) {
            $day = now('Asia/Jakarta')->subDays($daysAgo)->toDateString();

            return [$day => (int) ($perDay[$day] ?? 0)];
        });

        $total = (clone $posts)->count();
        $topCategory = (clone $posts)->select('category', DB::raw('count(*) as total'))->groupBy('category')->orderByDesc('total')->first();
        $lastUpdated = Post::approved()->max('updated_at');

        return view('ringkasan.index', [
            'days' => $days,
            'since' => $since,
            'total' => $total,
            'located' => (clone $posts)->whereNotNull('kecamatan')->count(),
            'urgent' => (clone $posts)->where('urgency', '>=', 4)->count(),
            'done' => (clone $posts)->where('status', PostStatus::Selesai)->count(),
            'issues' => $issues,
            'topCategory' => $topCategory?->category,
            'volume' => $volume,
            'markers' => Post::kecamatanMarkers(clone $posts),
            'points' => Post::mapPoints(clone $posts),
            'lastUpdated' => $lastUpdated ? Carbon::parse($lastUpdated) : null,
        ]);
    }
}
