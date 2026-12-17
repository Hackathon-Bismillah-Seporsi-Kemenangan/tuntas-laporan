<?php

namespace App\Http\Controllers;

use App\Enums\Category;
use App\Mail\CitizenReportCompleted;
use App\Models\CitizenReport;
use App\Models\Issue;
use App\Services\Privacy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CitizenReviewController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(CitizenReport::STATUSES)],
            // One complaint, opened from its pin on the staff map.
            'aduan' => ['nullable', 'integer'],
        ]);
        $activeStatus = $filters['status'] ?? null;

        return view('aduan.review', [
            'reports' => CitizenReport::with('updates')
                ->when($activeStatus, fn ($query, string $status) => $query->where('status', $status))
                ->when($filters['aduan'] ?? null, fn ($query, int $id) => $query->whereKey($id))
                ->latest('id')
                ->paginate(10)
                ->withQueryString(),
            'issues' => Issue::orderByDesc('id')->get(['id', 'title']),
            'activeStatus' => $activeStatus,
            'statusCounts' => CitizenReport::query()
                ->select('status', DB::raw('count(*) as total'))
                ->groupBy('status')
                ->pluck('total', 'status'),
        ]);
    }

    public function update(Request $request, CitizenReport $report): RedirectResponse
    {
        $data = $request->validate([
            'last_update' => ['required', 'integer'],
            'status' => ['required', Rule::in(CitizenReport::STATUSES)],
            'message' => ['nullable', 'string', 'max:500'],
            'category' => ['nullable', Rule::enum(Category::class)],
            'opd' => ['nullable', Rule::in(config('jember.opd'))],
            'issue_id' => ['nullable', 'integer', 'exists:issues,id'],
        ]);

        $completed = null;

        DB::transaction(function () use ($report, $data, &$completed) {
            // Lock the row so two officers cannot update the same report at once.
            $current = CitizenReport::lockForUpdate()->findOrFail($report->id);
            // Optimistic check: the form must be based on the latest timeline entry.
            if ((int) $data['last_update'] !== (int) ($current->updates()->max('id') ?? 0)) {
                throw ValidationException::withMessages(['status' => 'Petugas lain telah memperbarui aduan ini. Periksa status terbaru.']);
            }
            // Status only moves forward: diterima -> ditinjau -> ditangani -> selesai.
            if (array_search($data['status'], CitizenReport::STATUSES) < array_search($current->status, CitizenReport::STATUSES)) {
                throw ValidationException::withMessages(['status' => 'Pilih tahap saat ini atau tahap berikutnya.']);
            }
            $previous = $current->status;
            $current->fill(collect($data)->only(['category', 'opd', 'issue_id', 'status'])->all());
            $hasMessage = filled($data['message'] ?? null);
            $statusChanged = $current->isDirty('status');
            if ($current->isDirty()) {
                $current->save();
            }
            // Add a citizen-visible timeline entry only when status changed or the officer left a message.
            if ($statusChanged || $hasMessage) {
                $current->updates()->create([
                    'status' => $current->status,
                    'message' => $hasMessage ? Privacy::mask($data['message']) : null,
                ]);
                // Remember the first transition to "selesai" so the citizen is notified once.
                if ($previous !== 'selesai' && $current->status === 'selesai') {
                    $completed = $current;
                }
            }
        });

        // Send after commit: a mail failure must never undo the officer's update.
        if ($completed && filled($completed->email)) {
            try {
                Mail::to($completed->email)->send(new CitizenReportCompleted($completed));
            } catch (Throwable $error) {
                report($error);
            }
        }

        return back()->with('notice', 'Pembaruan aduan tersimpan.');
    }

    public function photo(CitizenReport $report): StreamedResponse
    {
        // Photos are private: officers only, never cached by the browser or a proxy.
        abort_unless($report->photo_path && Storage::disk('local')->exists($report->photo_path), 404);

        return Storage::disk('local')->response($report->photo_path, basename($report->photo_path), ['Cache-Control' => 'private, no-store']);
    }

    public function video(CitizenReport $report): StreamedResponse
    {
        // Same privacy rule as the photo: officers only, no caching.
        abort_unless($report->video_path && Storage::disk('local')->exists($report->video_path), 404);

        return Storage::disk('local')->response($report->video_path, basename($report->video_path), ['Cache-Control' => 'private, no-store']);
    }
}
