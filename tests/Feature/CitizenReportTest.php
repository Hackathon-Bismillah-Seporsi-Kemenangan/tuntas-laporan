<?php

use App\Mail\CitizenReportCompleted;
use App\Mail\CitizenReportReceived;
use App\Models\CitizenReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->sample = json_decode(trim(file_get_contents(base_path('data/seed/citizen_reports.jsonl'))), true, flags: JSON_THROW_ON_ERROR);
    $this->sample['submission'] = (string) Str::uuid();
});

it('accepts a citizen report once and tracks staff updates with its private code', function () {
    Mail::fake();
    $this->sample['email'] = 'warga@example.com';
    $this->get('/aduan')->assertOk()->assertSee('Patokan lokasi');
    $this->sample['description'] .= ' @warga';
    $this->post('/aduan', $this->sample)->assertRedirect('/aduan/diterima');
    $code = session('complaint_receipt');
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
