<?php

use App\Jobs\RefreshData;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('starts one background refresh, even when clicked twice', function () {
    Queue::fake();

    $this->postJson('/perbarui')->assertOk()->assertJson(['state' => 'running', 'step' => 0, 'total' => 4]);
    $this->postJson('/perbarui')->assertOk();

    Queue::assertPushed(RefreshData::class, 1);
    $this->getJson('/perbarui')->assertJson(['state' => 'running', 'label' => 'Menunggu antrean']);
});

it('starts a new run once the previous one is done or stale', function () {
    Queue::fake();
    RefreshData::status(['state' => 'done']);
    $this->postJson('/perbarui');

    RefreshData::status(['state' => 'running', 'started_at' => now()->subHours(3)->toIso8601String()]);
    $this->postJson('/perbarui');

    Queue::assertPushed(RefreshData::class, 2);
});

it('runs every crawler and the classifier, and keeps going when one platform fails', function () {
    Artisan::shouldReceive('call')->once()->with('crawl:tiktok', ['--limit' => 10, '--comments' => 10, '--days' => 7])->andReturn(0);
    Artisan::shouldReceive('call')->once()->with('crawl:instagram', Mockery::any())->andThrow(new RuntimeException('Apify down'));
    Artisan::shouldReceive('call')->once()->with('crawl:threads', Mockery::any())->andReturn(0);
    Artisan::shouldReceive('call')->once()->with('pipeline:classify', [])->andReturn(1);

    (new RefreshData)->handle();

    expect(RefreshData::status())->toMatchArray([
        'state' => 'done',
        'step' => 4,
        'errors' => ['Mengambil data Instagram gagal', 'Mengklasifikasi laporan dengan AI gagal'],
    ]);
});

it('never retries a paid run and outlives the queue retry window', function () {
    $job = new RefreshData;

    expect($job->tries)->toBe(1)
        ->and(config('queue.connections.database.retry_after'))->toBeGreaterThan($job->timeout);
});

it('shows the refresh button on every page', function (string $page) {
    $this->get($page)->assertOk()->assertSee('form="refresh-form"', false)->assertSee('id="refresh-dialog"', false);
})->with(['/ringkasan', '/laporan', '/peta', '/isu']);
