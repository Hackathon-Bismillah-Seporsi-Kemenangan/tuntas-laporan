<?php

use App\Mail\CitizenReportCompleted;
use App\Mail\CitizenReportReceived;
use App\Models\CitizenReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->sample = json_decode(trim(file_get_contents(base_path('data/seed/citizen_reports.jsonl'))), true, flags: JSON_THROW_ON_ERROR);
    $this->sample['submission'] = (string) Str::uuid();
});

it('accepts a citizen report once and tracks staff updates with its private code', function () {
    Mail::fake();
    $this->sample['email'] = 'warga@example.com';
    $this->get('/aduan')->assertRedirect('/');
    $this->get('/')->assertOk()->assertSee('Patokan lokasi');
    $this->sample['description'] .= ' @warga';
    $this->post('/aduan', $this->sample)->assertRedirect('/aduan/diterima');
    $code = session('complaint_receipt');
    expect(implode('-', str_split($code, 4)))->toMatch('/^'.now('Asia/Jakarta')->format('Y-md').'-[2-9A-HJ-NP-Z]{4}$/');
    Mail::assertSent(CitizenReportReceived::class, fn ($mail) => $mail->hasTo('warga@example.com') && $mail->code === implode('-', str_split($code, 4)));
    $this->get('/aduan/diterima')->assertOk()->assertSee(implode('-', str_split($code, 4)));
    $this->postJson('/aduan', $this->sample)->assertOk()->assertJsonPath('receipt', route('aduan.receipt'));
    // A retry must not send the receipt email again.
    Mail::assertSentCount(1);
    $this->assertDatabaseCount('citizen_reports', 1);
    $this->assertDatabaseCount('citizen_report_updates', 1);
    $report = CitizenReport::sole();
    expect($report->code_hash)->toBe(hash('sha256', $code))
        ->and($report->description)->not->toContain('@warga')
        ->and($report->email)->toBe('warga@example.com');
    // The email is encrypted at rest, never stored as plain text.
    $this->assertDatabaseMissing('citizen_reports', ['email' => 'warga@example.com']);
    $this->get('/tinjauan/aduan')->assertRedirect('/login');
    $this->patch(route('aduan.update', $report))->assertRedirect('/login');
    $this->actingAs(User::factory()->create())->get('/tinjauan/aduan')->assertOk()->assertSee($report->landmark);
    $update = ['last_update' => $report->updates()->sole()->id, 'status' => 'ditangani', 'message' => 'Petugas sedang mengecek lokasi.'];
    $this->patch(route('aduan.update', $report), $update)->assertSessionHasNoErrors();
    $this->patch(route('aduan.update', $report), $update)->assertSessionHasErrors('status');
    Mail::assertNotSent(CitizenReportCompleted::class);
    $this->patch(route('aduan.update', $report), ['last_update' => $report->updates()->max('id'), 'status' => 'selesai'])->assertSessionHasNoErrors();
    Mail::assertSent(CitizenReportCompleted::class, fn ($mail) => $mail->hasTo('warga@example.com'));
    Mail::assertSentCount(2);
    auth()->logout();
    $this->post('/aduan/lacak', ['code' => strtolower($code)])->assertOk()->assertSee('Ditangani')->assertSee($update['message'])->assertSee($report->landmark)->assertDontSee($report->description);
    $this->post('/aduan/lacak', ['code' => 'tidak-valid'])->assertSee('Kode belum ditemukan')->assertDontSee($update['message']);
});

it('moves to the next code when the short code already belongs to another report, and retries keep it', function () {
    $this->get('/aduan');
    $digest = hash_hmac('sha256', session()->token().'|'.$this->sample['submission'], config('app.key'));
    // Take the first code this submission would get, as if another report already owned it.
    $first = now('Asia/Jakarta')->format('Ymd');
    $bits = hexdec(substr($digest, 0, 5));
    foreach (range(0, 3) as $i) {
        $first .= '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'[($bits >> (5 * $i)) & 31];
    }
    CitizenReport::create(['code_hash' => hash('sha256', $first), 'submission_hash' => 'other', 'kecamatan' => 'Ambulu', 'landmark' => 'Pasar Ambulu', 'description' => 'Jalan berlubang di depan pasar.']);

    $this->post('/aduan', $this->sample)->assertRedirect('/aduan/diterima');
    $code = session('complaint_receipt');
    $this->post('/aduan', $this->sample)->assertRedirect('/aduan/diterima');

    expect($code)->not->toBe($first)
        ->and(session('complaint_receipt'))->toBe($code)
        ->and(CitizenReport::count())->toBe(2);
});

it('still tracks a report by its older 20-character code', function () {
    CitizenReport::create(['code_hash' => hash('sha256', 'ABCDEF0123456789ABCD'), 'kecamatan' => 'Ambulu', 'landmark' => 'Pasar Ambulu', 'description' => 'Jalan berlubang di depan pasar.'])
        ->updates()->create(['status' => 'diterima']);

    $this->post('/aduan/lacak', ['code' => 'abcd-ef01-2345-6789-abcd'])->assertOk()->assertSee('Pasar Ambulu');
});

it('filters citizen reports by status on the staff review page', function () {
    $diterima = CitizenReport::create(['code_hash' => hash('sha256', 'CODE1'), 'kecamatan' => 'Ambulu', 'landmark' => 'Pasar Ambulu', 'description' => 'Jalan berlubang di depan pasar.', 'status' => 'diterima']);
    $diterima->updates()->create(['status' => 'diterima']);
    $selesai = CitizenReport::create(['code_hash' => hash('sha256', 'CODE2'), 'kecamatan' => 'Semboro', 'landmark' => 'Balai Desa Semboro', 'description' => 'Lampu jalan padam.', 'status' => 'selesai']);
    $selesai->updates()->create(['status' => 'selesai']);

    $this->actingAs(User::factory()->create());
    $this->get('/tinjauan/aduan?status=diterima')->assertOk()->assertSee('Pasar Ambulu')->assertDontSee('Balai Desa Semboro');
    $this->get('/tinjauan/aduan?status=selesai')->assertOk()->assertSee('Balai Desa Semboro')->assertDontSee('Pasar Ambulu');
});

it('does not add a duplicate timeline entry when only category or opd changes without a message', function () {
    $report = CitizenReport::create(['code_hash' => hash('sha256', 'CODE3'), 'kecamatan' => 'Ambulu', 'landmark' => 'Pasar Ambulu', 'description' => 'Jalan berlubang di depan pasar.', 'status' => 'diterima']);
    $initial = $report->updates()->create(['status' => 'diterima']);

    $this->actingAs(User::factory()->create())
        ->patch(route('aduan.update', $report), [
            'last_update' => $initial->id,
            'status' => 'diterima',
            'category' => 'jalan_jembatan',
            'opd' => 'Dinas PU Bina Marga dan Sumber Daya Air',
        ])
        ->assertSessionHasNoErrors();

    expect($report->fresh()->category)->toBe('jalan_jembatan')
        ->and($report->updates()->count())->toBe(1);
});

it('re-encodes the optional photo for staff access', function () {
    Storage::fake('local');
    $this->post('/aduan', [...$this->sample, 'photo' => UploadedFile::fake()->image('lokasi.png', 32, 32)])->assertSessionHasNoErrors();
    $report = CitizenReport::sole();
    $bytes = Storage::disk('local')->get($report->photo_path);
    expect(getimagesizefromstring($bytes)['mime'])->toBeIn(['image/jpeg', 'image/webp']);
    $this->get(route('aduan.photo', $report))->assertRedirect('/login');
    $this->actingAs(User::factory()->create())->get(route('aduan.photo', $report))->assertOk()->assertStreamed();
});

it('rejects an invalid district, email and non-image attachment', function () {
    $this->postJson('/aduan', [...$this->sample, 'kecamatan' => 'Tidak terdaftar', 'email' => 'bukan-email', 'photo' => UploadedFile::fake()->create('catatan.txt')])
        ->assertUnprocessable()->assertJsonValidationErrors(['kecamatan', 'email', 'photo']);
    $this->assertDatabaseEmpty('citizen_reports');
});

it('rejects a non-video or oversized video attachment', function () {
    $this->postJson('/aduan', [...$this->sample, 'video' => UploadedFile::fake()->create('catatan.txt')])
        ->assertUnprocessable()->assertJsonValidationErrors(['video']);
    $this->postJson('/aduan', [...$this->sample, 'video' => UploadedFile::fake()->create('klip.mp4', 26000)])
        ->assertUnprocessable()->assertJsonValidationErrors(['video']);
    $this->assertDatabaseEmpty('citizen_reports');
});

it('streams the video only to staff or through a signed citizen link', function () {
    Storage::fake('local');
    Storage::disk('local')->put('aduan/contoh.mp4', 'video-bytes');
    $report = CitizenReport::create([
        'code_hash' => hash('sha256', 'ABCDEFGHIJKLMNOPQRST'),
        'kecamatan' => 'Ambulu',
        'landmark' => 'Pasar Ambulu',
        'description' => 'Jalan rusak di depan pasar.',
        'status' => 'diterima',
        'video_path' => 'aduan/contoh.mp4',
    ]);

    // Without the tracking code there is no signed URL, so the citizen route refuses the request.
    $this->get(route('aduan.video', $report))->assertForbidden();
    $this->get(URL::temporarySignedRoute('aduan.video', now()->addMinutes(5), ['report' => $report]))
        ->assertOk()->assertStreamed();

    $this->get(route('aduan.video.staff', $report))->assertRedirect('/login');
    $this->actingAs(User::factory()->create())->get(route('aduan.video.staff', $report))
        ->assertOk()->assertStreamed();
});

it('compresses an uploaded video with ffmpeg', function () {
    try {
        $ffmpeg = Process::run(['ffmpeg', '-version'])->successful();
    } catch (Throwable) {
        $ffmpeg = false;
    }
    if (! $ffmpeg) {
        $this->markTestSkipped('ffmpeg tidak tersedia di environment ini.');
    }

    $source = tempnam(sys_get_temp_dir(), 'uji-video-').'.mp4';
    Process::run(['ffmpeg', '-y', '-f', 'lavfi', '-i', 'color=c=red:s=320x240:d=1', '-pix_fmt', 'yuv420p', $source])->throw();
    Storage::fake('local');

    try {
        $this->post('/aduan', [...$this->sample, 'video' => new UploadedFile($source, 'klip.mp4', 'video/mp4', null, true)])
            ->assertSessionHasNoErrors();
    } finally {
        @unlink($source);
    }

    $report = CitizenReport::sole();
    expect($report->video_path)->toEndWith('.mp4');
    Storage::disk('local')->assertExists($report->video_path);
});

it('keeps the picked map point and shows the complaint as its own pin on the staff maps', function () {
    $this->post('/aduan', [...$this->sample, 'latitude' => '-8.17234567', 'longitude' => '113.70011'])->assertRedirect('/aduan/diterima');
    $report = CitizenReport::sole();
    expect((float) $report->latitude)->toBe(-8.17235)->and((float) $report->longitude)->toBe(113.70011);

    $this->actingAs(User::factory()->create());
    $this->get('/peta?hari=0')->assertOk()->assertSee('tinjauan\\/aduan?aduan='.$report->id, false);
    // Complaints have no platform, so a platform filter leaves them off the map.
    expect(CitizenReport::mapPoints(['hari' => 0, 'platform' => 'tiktok']))->toBeEmpty()
        ->and(CitizenReport::mapPoints(['hari' => 0])->sole()['latlng'])->toBe([-8.17235, 113.70011]);
    $this->get(route('aduan.review', ['aduan' => $report->id]))->assertOk()->assertSee("Aduan #{$report->id}");
});

it('rejects a map point outside Jember or with only one coordinate', function () {
    $this->post('/aduan', [...$this->sample, 'latitude' => '-6.2', 'longitude' => '106.8'])->assertSessionHasErrors(['latitude', 'longitude']);
    $this->post('/aduan', [...$this->sample, 'latitude' => '-8.17'])->assertSessionHasErrors('longitude');
    $this->assertDatabaseCount('citizen_reports', 0);
});

it('turns a voice recording into text through our Whisper server without storing it', function () {
    Storage::fake('local');
    Http::fake(['*/audio/transcriptions' => Http::response(['text' => ' Jalan berlubang di depan pasar. '])]);

    $this->postJson('/aduan/suara', ['audio' => UploadedFile::fake()->create('suara.webm', 40, 'audio/webm')])
        ->assertOk()->assertExactJson(['text' => 'Jalan berlubang di depan pasar.']);

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/audio/transcriptions')
        && collect($request->data())->contains(fn ($part) => $part['name'] === 'language' && $part['contents'] === 'id'));
    expect(Storage::disk('local')->allFiles())->toBeEmpty();
});

it('explains when the voice service is down and rejects a non-audio file', function () {
    Http::fake(['*/audio/transcriptions' => Http::response('down', 500)]);

    $this->postJson('/aduan/suara', ['audio' => UploadedFile::fake()->create('suara.webm', 40, 'audio/webm')])
        ->assertStatus(503)->assertJsonPath('message', 'Layanan suara sedang tidak tersedia. Silakan ketik penjelasan.');
    $this->postJson('/aduan/suara', ['audio' => UploadedFile::fake()->create('catatan.txt', 1, 'text/plain')])
        ->assertUnprocessable()->assertJsonValidationErrors('audio');
});
