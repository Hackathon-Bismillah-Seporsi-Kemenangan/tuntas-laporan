<?php

namespace App\Http\Controllers;

use App\Mail\CitizenReportReceived;
use App\Models\CitizenReport;
use App\Services\ComplaintPhoto;
use App\Services\ComplaintVideo;
use App\Services\Privacy;
use App\Services\SpeechToText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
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
            // Optional point from the form map; the box is Jember's outline, so a stray point cannot land elsewhere.
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-8.6,-7.9'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:113.2,114.1'],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'email' => ['nullable', 'email', 'max:255'],
            'photo' => ['nullable', 'bail', 'file', 'max:6144', 'mimes:jpeg,png', 'dimensions:max_width=5500,max_height=5500'],
            'video' => ['nullable', 'bail', 'file', 'max:25600', 'mimetypes:video/mp4,video/quicktime,video/3gpp,video/webm,video/x-matroska'],
        ], [
            'kecamatan.*' => 'Pilih kecamatan di Kabupaten Jember.',
            'landmark.*' => 'Tulis patokan lokasi, maksimal 200 karakter.',
            'description.*' => 'Jelaskan kejadian dalam 10–2.000 karakter.',
            'email.*' => 'Tulis alamat email yang valid, atau kosongkan.',
            'photo.*' => 'Pilih JPG atau PNG hingga 6 MB dan maksimal 5.500 piksel per sisi.',
            'video.*' => 'Pilih video MP4, MOV, 3GP, atau WebM maksimal 25 MB.',
            'submission.*' => 'Muat ulang formulir lalu coba kembali.',
        ]);
        // A retry from this form and session always returns the same private receipt.
        // HMAC (not a plain hash) so the code cannot be guessed without the app key.
        $digest = hash_hmac('sha256', $request->session()->token().'|'.$data['submission'], config('app.key'));
        $submission = hash('sha256', $digest);
        // shortcut: a retry that crosses midnight (Jakarta) gets a new date and so a second report; fine at citizen-form volume.
        $day = now('Asia/Jakarta')->format('Ymd');
        $code = null;
        // Compress before the transaction: ffmpeg can take a while and must not hold a DB lock.
        $videoPath = $request->hasFile('video') ? ComplaintVideo::store($request->file('video')) : null;
        $photoPath = null;
        $report = null;
        try {
            DB::transaction(function () use ($digest, $submission, $day, $data, $request, $videoPath, &$code, &$photoPath, &$report) {
                // Four characters can collide with another report: walk the digest until this submission owns the code.
                // The walk is deterministic, so a retry lands on the same code and createOrFirst returns the same report.
                foreach (range(0, 11) as $attempt) {
                    $code = $day.self::suffix($digest, $attempt);
                    $report = CitizenReport::createOrFirst(['code_hash' => hash('sha256', $code)], [
                        'submission_hash' => $submission,
                        'kecamatan' => $data['kecamatan'],
                        'landmark' => Privacy::mask($data['landmark']),
                        'latitude' => isset($data['latitude']) ? round((float) $data['latitude'], 5) : null,
                        'longitude' => isset($data['longitude']) ? round((float) $data['longitude'], 5) : null,
                        'description' => Privacy::mask($data['description']),
                        'email' => $data['email'] ?? null,
                        'video_path' => $videoPath,
                        'status' => 'diterima',
                    ]);
                    if ($report->submission_hash === $submission) {
                        break;
                    }
                    $report = null;
                }
                if (! $report) {
                    throw new \RuntimeException('No free tracking code for this submission.');
                }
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
            // The transaction rolled back, so remove the media that was already written to disk.
            if ($photoPath) {
                Storage::disk('local')->delete($photoPath);
            }
            if ($videoPath) {
                Storage::disk('local')->delete($videoPath);
            }
            throw $error;
        }
        // A retry reuses the existing report, so drop the freshly compressed duplicate video.
        if ($videoPath && ! $report->wasRecentlyCreated) {
            Storage::disk('local')->delete($videoPath);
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

    /**
     * Voice to text for the description field. The recording is only passed through, never stored.
     */
    public function transcribe(Request $request, SpeechToText $speech): JsonResponse
    {
        $request->validate([
            // Browsers record webm (Chrome, Firefox), ogg (older Firefox) or mp4 (Safari); audio-only files often sniff as video/*.
            'audio' => ['required', 'file', 'max:10240', 'mimetypes:audio/webm,audio/ogg,audio/mp4,audio/x-m4a,audio/aac,audio/mpeg,audio/wav,audio/x-wav,video/webm,video/ogg,video/mp4'],
        ], ['audio.*' => 'Rekaman suara tidak bisa dibaca. Coba rekam lagi, maksimal 2 menit.']);

        try {
            $text = $speech->transcribe($request->file('audio'));
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Layanan suara sedang tidak tersedia. Silakan ketik penjelasan.'], 503);
        }

        return response()->json(['text' => Str::limit($text, 2000, '')]);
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
            // New codes are YYYYMMDD + 4 characters; the older 20-hex codes stay valid for reports filed before.
            if (preg_match('/^(\d{8}[2-9A-HJ-NP-Z]{4}|[A-F0-9]{20})$/D', $code)) {
                $report = CitizenReport::with('updates')->where('code_hash', hash('sha256', $code))->first();
            }
        }

        // A signed, short-lived URL lets the browser stream the private video with the code in hand.
        $videoUrl = $report?->video_path
            ? URL::temporarySignedRoute('aduan.video', now()->addMinutes(30), ['report' => $report])
            : null;

        return response()->view('aduan.track', compact('report', 'searched', 'videoUrl'))->header('Cache-Control', 'no-store, private');
    }

    public function video(CitizenReport $report): StreamedResponse
    {
        // Signature is checked by the route middleware; the file stays on the private disk.
        abort_unless($report->video_path && Storage::disk('local')->exists($report->video_path), 404);

        return Storage::disk('local')->response($report->video_path, basename($report->video_path), ['Cache-Control' => 'private, no-store']);
    }

    // Four characters from 20 bits of the digest; no 0/O/1/I so a code read aloud or retyped is not mistaken.
    private static function suffix(string $digest, int $attempt): string
    {
        $bits = hexdec(substr($digest, $attempt * 5, 5));

        return implode('', array_map(fn (int $i) => '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'[($bits >> (5 * $i)) & 31], range(0, 3)));
    }
}
