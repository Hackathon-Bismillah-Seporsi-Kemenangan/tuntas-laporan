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

    $this->postJson('/perbarui')->assertOk()->assertJson(['state' => 'running', 'step' => 0, 'total' => 3]);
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

function startRun(): string
{
    $runId = now()->toIso8601String();
    RefreshData::status(['state' => 'running', 'step' => 0, 'errors' => [], 'pid' => null, 'started_at' => $runId]);

    return $runId;
}

it('allows only the daily number of runs and resets the next day in Jember time', function () {
    Queue::fake();
    config(['jember.refresh_daily_limit' => 3]);
    $this->travelTo(now('Asia/Jakarta')->setTime(23, 0));

    foreach (range(1, 3) as $run) {
        $this->postJson('/perbarui')->assertOk()->assertJson(['state' => 'running', 'runs_today' => $run, 'daily_limit' => 3]);
        RefreshData::status(['state' => 'done']);
    }
    // The fourth click starts nothing and only reports the status.
    $this->postJson('/perbarui')->assertOk()->assertJson(['state' => 'done', 'runs_today' => 3]);
    Queue::assertPushed(RefreshData::class, 3);

    $this->travel(2)->hours();
    $this->postJson('/perbarui')->assertJson(['state' => 'running', 'runs_today' => 1]);
    Queue::assertPushed(RefreshData::class, 4);
});

it('runs every crawler and the classifier, and keeps going when one platform fails', function () {
    Artisan::shouldReceive('call')->once()->with('crawl:tiktok', ['--limit' => 10, '--comments' => 10, '--days' => 7])->andReturn(0);
    Artisan::shouldReceive('call')->once()->with('crawl:instagram', Mockery::any())->andThrow(new RuntimeException('Apify down'));
    Artisan::shouldReceive('call')->once()->with('crawl:threads', Mockery::any())->andReturn(0);
    Artisan::shouldReceive('call')->once()->with('pipeline:classify', [])->andReturn(1);
    Artisan::shouldReceive('call')->once()->with('pipeline:decide-videos', [])->andReturn(0);

    (new RefreshData(startRun()))->handle();

    expect(RefreshData::status())->toMatchArray([
        'state' => 'done',
        'step' => 3,
        'pid' => null,
        'errors' => ['Mengambil data Instagram gagal', 'Mengklasifikasi laporan dengan AI gagal'],
    ]);
});

it('stops after the current step when Hentikan is clicked', function () {
    $runId = startRun();
    Artisan::shouldReceive('call')->once()->with('crawl:tiktok', Mockery::any())->andReturnUsing(function () {
        // Clicked while the platforms are being crawled.
        test()->deleteJson('/perbarui')->assertJson(['state' => 'stopping']);

        return 0;
    });
    Artisan::shouldReceive('call')->once()->with('crawl:instagram', Mockery::any())->andReturn(0);
    Artisan::shouldReceive('call')->once()->with('crawl:threads', Mockery::any())->andReturn(0);
    Artisan::shouldReceive('call')->never()->with('pipeline:classify', Mockery::any());
    Artisan::shouldReceive('call')->never()->with('pipeline:decide-videos', Mockery::any());

    (new RefreshData($runId))->handle();

    expect(RefreshData::status())->toMatchArray(['state' => 'cancelled', 'label' => 'Dihentikan']);
});

it('cancels a queued run right away, and the job does nothing when a worker picks it up later', function () {
    Queue::fake();
    $this->postJson('/perbarui');
    $job = Queue::pushed(RefreshData::class)->first();

    $this->deleteJson('/perbarui')->assertJson(['state' => 'cancelled']);

    Artisan::shouldReceive('call')->never();
    $job->handle();
    expect(RefreshData::status()['state'])->toBe('cancelled');
});

it('marks a run failed when its worker process is gone, so the dialog stops showing it', function () {
    startRun();
    // A PID that cannot exist.
    RefreshData::status(['step' => 1, 'pid' => 99999999]);

    $this->getJson('/perbarui')->assertJson(['state' => 'failed', 'label' => 'Proses terhenti']);
    expect(RefreshData::isRunning())->toBeFalse();
});

it('ignores a job from an older run', function () {
    $oldRunId = startRun();
    $this->travel(1)->minutes();
    startRun();

    Artisan::shouldReceive('call')->never();
    (new RefreshData($oldRunId))->handle();

    expect(RefreshData::status()['state'])->toBe('running');
});

it('never retries a paid run and outlives the queue retry window', function () {
    $job = new RefreshData('run');

    expect($job->tries)->toBe(1)
        ->and(config('queue.connections.database.retry_after'))->toBeGreaterThan($job->timeout);
});

it('shows the refresh button on every page', function (string $page) {
    $this->get($page)->assertOk()->assertSee('form="refresh-form"', false)->assertSee('id="refresh-dialog"', false);
})->with(['/ringkasan', '/laporan', '/peta', '/isu']);
