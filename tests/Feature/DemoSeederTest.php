<?php

use App\Enums\ReviewStatus;
use App\Models\CitizenReport;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\CitizenReportSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds a realistic spread of demo reports that the dashboard can show', function () {
    $this->seed(DemoSeeder::class);

    $approved = Post::where('review_status', ReviewStatus::Approved);
    expect(Post::count())->toBe(180)
        ->and(Post::whereNull('raw_post_id')->count())->toBe(0)
        ->and((clone $approved)->distinct()->count('kecamatan'))->toBeGreaterThan(20)
        ->and(Post::where('review_status', ReviewStatus::Pending)->count())->toBeGreaterThan(0);

    $this->actingAs(User::factory()->create())->get('/laporan?hari=0')->assertOk();
});

it('seeds citizen complaints, each at a point inside its own kecamatan, with a matching timeline', function () {
    $this->seed(CitizenReportSeeder::class);

    $shapes = collect(json_decode(file_get_contents(public_path('geo/jember-kecamatan.geojson')), true)['features'])
        ->mapWithKeys(fn (array $feature) => [$feature['properties']['name'] => $feature['geometry']]);
    $reports = CitizenReport::with('updates')->get();

    expect($reports)->toHaveCount(60);
    $reports->each(function (CitizenReport $report) use ($shapes) {
        $geometry = $shapes[$report->kecamatan];
        $rings = $geometry['type'] === 'MultiPolygon' ? array_merge(...$geometry['coordinates']) : $geometry['coordinates'];
        expect(CitizenReportSeeder::inside($rings, (float) $report->longitude, (float) $report->latitude))->toBeTrue()
            ->and($report->updates->last()->status)->toBe($report->status);
    });
});
