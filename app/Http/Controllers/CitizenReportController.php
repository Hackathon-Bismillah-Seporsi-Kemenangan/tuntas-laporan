<?php

namespace App\Http\Controllers;

use App\Mail\CitizenReportReceived;
use App\Models\CitizenReport;
use App\Services\ComplaintPhoto;
use App\Services\Privacy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class CitizenReportController extends Controller
{
    public function create(): Response
    {
        // Private cache: the form carries a one-time submission id and the session receipt.
        return response()->view(
            'aduan.create',
            ['nonce' => (string) Str::uuid()]
        )->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'submission' => ['required', 'uuid'],
            'kecamatan' => ['required', Rule::in(array_keys(config('jember.kecamatan')))],
            'landmark' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'email' => ['nullable', 'email', 'max:255'],
            'photo' => ['nullable', 'bail', 'file', 'max:6144', 'mimes:jpeg,png', 'dimensions:max_width=5500,max_height=5500'],
        ], [
            'kecamatan.*' => 'Pilih kecamatan di Kabupaten Jember.',
            'landmark.*' => 'Tulis patokan lokasi, maksimal 200 karakter.',
            'description.*' => 'Jelaskan kejadian dalam 10–2.000 karakter.',
            'email.*' => 'Tulis alamat email yang valid, atau kosongkan.',
            'photo.*' => 'Pilih JPG atau PNG hingga 6 MB dan maksimal 5.500 piksel per sisi.',
            'submission.*' => 'Muat ulang formulir lalu coba kembali.',
        ]);
        // A retry from this form and session always returns the same private receipt.
        // HMAC (not a plain hash) so the code cannot be guessed without the app key.
        $digest = hash_hmac('sha256', $request->session()->token().'|'.$data['submission'], config('app.key'));
        $code = strtoupper(substr($digest, 0, 20));
        $photoPath = null;
        $report = null;
        try {
            DB::transaction(function () use ($code, $data, $request, &$photoPath, &$report) {
                // createOrFirst makes concurrent retries idempotent: the same code never creates a second report.
                $report = CitizenReport::createOrFirst(['code_hash' => hash('sha256', $code)], [
                    'kecamatan' => $data['kecamatan'],
                    'landmark' => Privacy::mask($data['landmark']),
                    'description' => Privacy::mask($data['description']),
                    'email' => $data['email'] ?? null,
                    'status' => 'diterima',
                ]);
                // Photo and the first timeline entry only exist for a genuinely new report.
                if ($report->wasRecentlyCreated) {
                    if ($request->hasFile('photo')) {
                        $photoPath = ComplaintPhoto::store($request->file('photo'));
                        $report->update(['photo_path' => $photoPath]);
                    }
                    $report->updates()->create(['status' => 'diterima']);
                }
            });
        } catch (Throwable $error) {
            // The transaction rolled back, so remove the photo that was already written to disk.
            if ($photoPath) {
                Storage::disk('local')->delete($photoPath);
            }
            throw $error;
        }
        $request->session()->put('complaint_receipt', $code);

        // Email the tracking code once, only when this request really created the report.
        if ($report?->wasRecentlyCreated && filled($report->email)) {
            try {
                Mail::to($report->email)->send(new CitizenReportReceived($report, implode('-', str_split($code, 4))));
            } catch (Throwable $error) {
                report($error);
            }
        }

        // The form is submitted via fetch(), so it expects a JSON receipt URL instead of a redirect.
        if ($request->expectsJson()) {
            return response()->json(['receipt' => route('aduan.receipt')]);
        }

        return redirect()->route('aduan.receipt');
    }

    public function receipt(Request $request): Response|RedirectResponse
    {
        // The code lives only in this session; without it there is nothing to show.
        $code = $request->session()->get('complaint_receipt');
        if (! $code) {
            return redirect()->route('aduan.create');
        }

        return response()->view('aduan.receipt', ['code' => implode('-', str_split($code, 4))])->header('Cache-Control', 'no-store, private');
    }

    public function track(Request $request): Response
    {
        $report = null;
        $searched = $request->isMethod('post');
        if ($searched && is_string($request->input('code'))) {
            // Accept the code typed with or without dashes/spaces, then look it up by hash.
            $code = strtoupper(str_replace(['-', ' '], '', trim($request->input('code'))));
            if (preg_match('/^[A-F0-9]{20}$/D', $code)) {
                $report = CitizenReport::with('updates')->where('code_hash', hash('sha256', $code))->first();
            }
        }

        return response()->view('aduan.track', compact('report', 'searched'))->header('Cache-Control', 'no-store, private');
    }
}
