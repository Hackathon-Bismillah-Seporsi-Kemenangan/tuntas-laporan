<?php

use App\Models\CitizenReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->sample = json_decode(trim(file_get_contents(base_path('data/seed/citizen_reports.jsonl'))), true, flags: JSON_THROW_ON_ERROR);
    $this->sample['submission'] = (string) Str::uuid();
});

it('accepts a citizen report once and tracks staff updates with its private code', function () {
    $this->get('/aduan')->assertOk()->assertSee('Patokan lokasi');
    $this->sample['description'] .= ' @warga';
    $this->post('/aduan', $this->sample)->assertRedirect('/aduan/diterima');
    $code = session('complaint_receipt');
    $this->get('/aduan/diterima')->assertOk()->assertSee(implode('-', str_split($code, 4)));
    $this->postJson('/aduan', $this->sample)->assertOk()->assertJsonPath('receipt', route('aduan.receipt'));
    $this->assertDatabaseCount('citizen_reports', 1);
    $this->assertDatabaseCount('citizen_report_updates', 1);
    $report = CitizenReport::sole();
    expect($report->code_hash)->toBe(hash('sha256', $code))
        ->and($report->description)->not->toContain('@warga');
    $this->get('/tinjauan/aduan')->assertRedirect('/login');
    $this->patch(route('aduan.update', $report))->assertRedirect('/login');
    $this->actingAs(User::factory()->create())->get('/tinjauan/aduan')->assertOk()->assertSee($report->landmark);
    $update = ['last_update' => $report->updates()->sole()->id, 'status' => 'ditangani', 'message' => 'Petugas sedang mengecek lokasi.'];
    $this->patch(route('aduan.update', $report), $update)->assertSessionHasNoErrors();
    $this->patch(route('aduan.update', $report), $update)->assertSessionHasErrors('status');
    auth()->logout();
    $this->post('/aduan/lacak', ['code' => strtolower($code)])->assertOk()->assertSee('Ditangani')->assertSee($update['message'])->assertDontSee($report->description);
    $this->post('/aduan/lacak', ['code' => 'tidak-valid'])->assertSee('Kode belum ditemukan')->assertDontSee($update['message']);
});

it('re-encodes the optional photo for staff access', function () {
    Storage::fake('local');
    $this->post('/aduan', [...$this->sample, 'photo' => UploadedFile::fake()->image('lokasi.png', 32, 32)])->assertSessionHasNoErrors();
    $report = CitizenReport::sole();
    $bytes = Storage::disk('local')->get($report->photo_path);
    expect(getimagesizefromstring($bytes)['mime'])->toBe('image/jpeg');
    $this->get(route('aduan.photo', $report))->assertRedirect('/login');
    $this->actingAs(User::factory()->create())->get(route('aduan.photo', $report))->assertOk()->assertStreamed();
});

it('rejects an invalid district and a non-image attachment', function () {
    $this->postJson('/aduan', [...$this->sample, 'kecamatan' => 'Tidak terdaftar', 'photo' => UploadedFile::fake()->create('catatan.txt')])
        ->assertUnprocessable()->assertJsonValidationErrors(['kecamatan', 'photo']);
    $this->assertDatabaseEmpty('citizen_reports');
});
