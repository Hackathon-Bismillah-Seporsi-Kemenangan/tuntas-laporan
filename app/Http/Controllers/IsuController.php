<?php

namespace App\Http\Controllers;

use App\Enums\Category;
use App\Enums\PostStatus;
use App\Models\Issue;
use App\Models\RawPost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class IsuController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(PostStatus::class)],
            'opd' => ['nullable', Rule::in(config('jember.opd'))],
            'kategori' => ['nullable', Rule::enum(Category::class)],
            'kecamatan' => ['nullable', Rule::in(array_keys(config('jember.kecamatan')))],
            'hari' => ['nullable', Rule::in([0, 7, 30])],
            'isu' => ['nullable', 'integer'],
        ]);
        $days = (int) ($filters['hari'] ?? 7);

        $all = Issue::withStats($days)->get();
        $issues = Issue::withStats($days)
            ->when($filters['q'] ?? null, fn (Builder $q, string $search) => $q->whereLike('title', "%{$search}%"))
            ->when($filters['status'] ?? null, fn (Builder $q, string $v) => $q->where('status', $v))
            ->when($filters['opd'] ?? null, fn (Builder $q, string $v) => $q->where('opd', $v))
            ->when($filters['kategori'] ?? null, fn (Builder $q, string $v) => $q->where('category', $v))
            ->when($filters['kecamatan'] ?? null, fn (Builder $q, string $v) => $q->where('kecamatan', $v))
            ->get();

        $selected = $issues->firstWhere('id', (int) ($filters['isu'] ?? 0)) ?? $issues->first();
        $selected?->load('notes.user');
        $active = $all->where('status', '!=', PostStatus::Selesai);

        return view('isu.index', [
            'issues' => $issues,
            'selected' => $selected,
            // The most urgent, then most liked report as the example quote.
            'example' => $selected?->posts()->approved()->orderByDesc('urgency')
                ->orderByDesc(RawPost::selectRaw('coalesce(likes, 0)')->whereColumn('raw_posts.id', 'posts.raw_post_id'))->first(),
            'active' => $active,
            'urgentCount' => $active->where('max_urgency', '>=', 4)->count(),
            'doneCount' => $all->where('status', PostStatus::Selesai)->count(),
            'filters' => $filters,
            'days' => $days,
        ]);
    }

    /**
     * Change the status and/or add a note. Every change is kept as a history entry.
     */
    public function storeNote(Request $request, Issue $issue): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::enum(PostStatus::class)],
            'body' => ['nullable', 'string', 'max:1000', 'required_without:status'],
        ]);

        if (($validated['status'] ?? null) === $issue->status->value) {
            unset($validated['status']);
        }

        if (array_filter($validated)) {
            $issue->notes()->create([...$validated, 'user_id' => $request->user()->id]);
            $issue->update(array_filter(['status' => $validated['status'] ?? null]));
        }

        return back();
    }
}
