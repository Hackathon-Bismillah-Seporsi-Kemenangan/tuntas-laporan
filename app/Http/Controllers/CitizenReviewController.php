<?php

namespace App\Http\Controllers;

use App\Enums\Category;
use App\Models\CitizenReport;
use App\Models\Issue;
use App\Services\Privacy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CitizenReviewController extends Controller
{
    public function index(): View
    {
        return view('aduan.review', [
            'reports' => CitizenReport::with('updates')->latest('id')->paginate(10),
            'issues' => Issue::orderByDesc('id')->get(['id', 'title']),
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

        DB::transaction(function () use ($report, $data) {
            // Lock the row so two officers cannot update the same report at once.
            $current = CitizenReport::lockForUpdate()->findOrFail($report->id);
            // Optimistic check: the form must be based on the latest timeline entry.
            if ((int) $data['last_update'] !== (int) $current->updates()->max('id')) {
                throw ValidationException::withMessages(['status' => 'Petugas lain telah memperbarui aduan ini. Periksa status terbaru.']);
            }
            // Status only moves forward: diterima -> ditinjau -> ditangani -> selesai.
            if (array_search($data['status'], CitizenReport::STATUSES) < array_search($current->status, CitizenReport::STATUSES)) {
                throw ValidationException::withMessages(['status' => 'Pilih tahap saat ini atau tahap berikutnya.']);
            }
            $current->fill(collect($data)->only(['category', 'opd', 'issue_id', 'status'])->all());
            // Add a timeline entry only when something changed, so the history stays meaningful.
            if ($current->isDirty() || filled($data['message'] ?? null)) {
                $current->save();
                $current->updates()->create(['status' => $current->status, 'message' => filled($data['message'] ?? null) ? Privacy::mask($data['message']) : null]);
            }
        });

        return back()->with('notice', 'Pembaruan aduan tersimpan.');
    }

    public function photo(CitizenReport $report): StreamedResponse
    {
        // Photos are private: officers only, never cached by the browser or a proxy.
        abort_unless($report->photo_path && Storage::disk('local')->exists($report->photo_path), 404);

        return Storage::disk('local')->response($report->photo_path, 'foto-aduan.jpg', ['Cache-Control' => 'private, no-store']);
    }
}
