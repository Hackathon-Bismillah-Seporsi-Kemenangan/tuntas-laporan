<?php

use App\Enums\Category;
use App\Enums\PostStatus;
use App\Enums\Urgency;
use App\Models\Issue;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

function floodPosts(): void
{
    Post::factory()->create(['category' => Category::BanjirBencana, 'kecamatan' => 'Semboro', 'urgency' => Urgency::Darurat, 'platform' => 'tiktok', 'opd' => 'BPBD', 'title' => 'Air masuk rumah warga', 'text_masked' => 'Air masuk rumah sejak pagi', 'likes' => 0]);
    Post::factory()->create(['category' => Category::BanjirBencana, 'kecamatan' => 'Semboro', 'urgency' => Urgency::Tinggi, 'platform' => 'instagram', 'opd' => 'BPBD']);
    Post::factory()->create(['category' => Category::BanjirBencana, 'kecamatan' => 'Semboro', 'urgency' => Urgency::Sedang, 'platform' => 'tiktok', 'opd' => null]);
    Post::factory()->create(['category' => Category::JalanJembatan, 'kecamatan' => 'Ambulu', 'urgency' => Urgency::Rendah]);
    Post::factory()->create(['category' => Category::Lainnya, 'kecamatan' => 'Ambulu', 'urgency' => Urgency::Saran]);
    Post::factory()->withoutLocation()->create(['category' => Category::JalanJembatan, 'urgency' => Urgency::Saran]);
}

it('groups located reports into one issue per category and kecamatan', function () {
    floodPosts();

    $this->artisan('pipeline:cluster')->expectsOutputToContain('Grouped 4 reports, 2 new issues.')->assertSuccessful();

    $flood = Issue::where('kecamatan', 'Semboro')->sole();
    expect($flood->title)->toBe('Banjir & Bencana di Semboro')
        ->and($flood->opd)->toBe('BPBD')
        ->and($flood->posts()->count())->toBe(3);
    // "Lainnya" and reports without kecamatan are not grouped.
    expect(Post::whereNull('issue_id')->count())->toBe(2);

    // New reports join the open issue; a finished issue stays closed and a new one opens.
    $flood->update(['status' => PostStatus::Selesai]);
    Post::factory()->create(['category' => Category::BanjirBencana, 'kecamatan' => 'Semboro']);
    Post::factory()->create(['category' => Category::JalanJembatan, 'kecamatan' => 'Ambulu']);
    $this->artisan('pipeline:cluster')->expectsOutputToContain('Grouped 2 reports, 1 new issues.');
    expect(Issue::where('kecamatan', 'Semboro')->count())->toBe(2)
        ->and(Issue::where('kecamatan', 'Ambulu')->sole()->posts()->count())->toBe(2);
});

it('computes issue stats over the period', function () {
    floodPosts();
    Post::factory()->create(['category' => Category::BanjirBencana, 'kecamatan' => 'Semboro', 'urgency' => Urgency::Darurat, 'posted_at' => now()->subDays(20)]);
    $this->artisan('pipeline:cluster');

    $flood = Issue::withStats(7)->where('kecamatan', 'Semboro')->sole();
    expect($flood->reports_count)->toBe(3)
        ->and($flood->platforms_count)->toBe(2)
        ->and($flood->urgency())->toBe(Urgency::Darurat);

    expect(Issue::withStats(30)->where('kecamatan', 'Semboro')->sole()->reports_count)->toBe(4);
    expect(Issue::withStats(7)->pluck('kecamatan')->all())->toBe(['Semboro', 'Ambulu']);
});

it('shows the ringkasan page', function () {
    floodPosts();
    Post::factory()->create(['status' => PostStatus::Selesai, 'kecamatan' => 'Puger', 'urgency' => Urgency::Saran]);
    $this->artisan('pipeline:cluster');

    $this->get('/')->assertRedirect('/ringkasan');
    $this->get('/ringkasan')->assertOk()
        ->assertSeeInOrder(['Laporan warga', '7', '6 berlokasi · 1 tanpa lokasi'])
        ->assertSeeInOrder(['Laporan mendesak', '2'])
        ->assertSeeInOrder(['Laporan selesai', '1', '14%'])
        ->assertSeeInOrder(['5 isu prioritas', 'Banjir &amp; Bencana di Semboro', 'Jalan &amp; Jembatan di Ambulu'], false);
});

it('shows the peta page with filtered markers', function () {
    floodPosts();

    $response = $this->get('/peta?kategori=banjir_bencana')->assertOk()->assertSee('3 laporan · 3 berlokasi · 0 tanpa lokasi');
    $markers = $response->viewData('markers');
    expect($markers)->toHaveCount(1)
        ->and($markers[0]['kecamatan'])->toBe('Semboro')
        ->and($markers[0]['total'])->toBe(3)
        ->and($markers[0]['most_category'])->toBe('Banjir & Bencana')
        ->and($markers[0]['top']['title'])->toBe('Air masuk rumah warga')
        ->and($markers[0]['urgencies']->pluck('total', 'label')->all())->toBe(['5 Darurat' => 1, '4 Tinggi' => 1, '3 Sedang' => 1]);
});

it('lists issues and keeps status changes and notes as history', function () {
    floodPosts();
    $this->artisan('pipeline:cluster');
    $flood = Issue::where('kecamatan', 'Semboro')->sole();

    $this->get('/isu')->assertOk()
        ->assertSeeInOrder(['Banjir &amp; Bencana di Semboro', 'Jalan &amp; Jembatan di Ambulu'], false)
        ->assertSee('ISU #'.$flood->code())
        ->assertSee('Air masuk rumah sejak pagi');

    $this->post("/isu/{$flood->id}/catatan", ['status' => 'ditangani'])->assertRedirect();
    $this->post("/isu/{$flood->id}/catatan", ['body' => 'Tim berkoordinasi untuk asesmen lapangan.'])->assertRedirect();
    // Choosing the current status again adds nothing.
    $this->post("/isu/{$flood->id}/catatan", ['status' => 'ditangani']);

    expect($flood->fresh()->status)->toBe(PostStatus::Ditangani)
        ->and($flood->notes()->count())->toBe(2);

    $this->get("/isu?isu={$flood->id}&status=ditangani")->assertOk()
        ->assertSee('Tim berkoordinasi untuk asesmen lapangan.')
        ->assertDontSee('Jalan &amp; Jembatan di Ambulu', false);

    $this->post("/isu/{$flood->id}/catatan", [])->assertSessionHasErrors('body');
});

it('has a boundary for every kecamatan, named like the config', function () {
    $boundaries = json_decode(file_get_contents(public_path('geo/jember-kecamatan.geojson')), true);

    expect(collect($boundaries['features'])->pluck('properties.name')->sort()->values()->all())
        ->toBe(collect(config('jember.kecamatan'))->keys()->sort()->values()->all());
});
