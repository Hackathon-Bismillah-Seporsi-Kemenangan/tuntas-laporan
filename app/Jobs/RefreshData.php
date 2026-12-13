<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Concurrency;
use Throwable;

/**
 * "Perbarui" button: crawl every platform, then classify and group the new posts.
 * Progress lives in the cache so the page can poll it.
 */
class RefreshData implements ShouldQueue
{
    use Queueable;

    public const STATUS_KEY = 'refresh-data:status';

    // Steps run in order; the commands of one step run at the same time, so the three Apify crawls run side by side instead of one after another.
    // Small runs keep Apify cost (about $1 per click) and each sync call well under its 300s limit.
    public const STEPS = [
        ['Mengambil data TikTok, Instagram, dan Threads', [
            'crawl:tiktok' => 'Mengambil data TikTok',
            'crawl:instagram' => 'Mengambil data Instagram',
            'crawl:threads' => 'Mengambil data Threads',
        ]],
        ['Mengklasifikasi laporan dengan AI', ['pipeline:classify' => 'Mengklasifikasi laporan dengan AI']],
        // After the crawl refreshed view and like counts, so a video that went viral since its rejection is approved.
        ['Memeriksa ulang video yang makin ramai', ['pipeline:decide-videos' => 'Memeriksa ulang video yang makin ramai']],
    ];

    private const CRAWL_OPTIONS = ['--limit' => 10, '--comments' => 10, '--days' => 7];

    // A paid crawl must never run twice because of a retry.
    public int $tries = 1;

    // Crawls take about 8 minutes, classification up to 40 on the slow Ollama laptop.
    public int $timeout = 3600;

    /**
     * @param  string  $runId  The started_at of the click that queued this job; a job from an older or stopped run does nothing.
     */
    public function __construct(public string $runId) {}

    public function handle(): void
    {
        if (! self::isCurrent($this->runId)) {
            return;
        }

        $errors = [];
        self::status(['pid' => getmypid()]);

        foreach (self::STEPS as $index => [$label, $commands]) {
            if (self::stopRequested()) {
                self::finish('cancelled', 'Dihentikan', $errors);

                return;
            }

            self::status(['step' => $index + 1, 'label' => $label, 'errors' => $errors]);

            // A loop, not nested arrow functions on one line: the closure serializer would pick the outer one.
            $tasks = [];
            foreach (array_keys($commands) as $command) {
                $tasks[$command] = static fn () => self::runCommand($command);
            }

            try {
                $succeeded = Concurrency::run($tasks, $this->timeout);
            } catch (Throwable $e) {
                // A child process died (out of memory, killed) before it could report back.
                report($e);
                $succeeded = [];
            }

            // One platform failing should not stop the others.
            foreach ($commands as $command => $commandLabel) {
                if (! ($succeeded[$command] ?? false)) {
                    $errors[] = $commandLabel.' gagal';
                }
            }
        }

        self::stopRequested()
            ? self::finish('cancelled', 'Dihentikan', $errors)
            : self::finish('done', 'Selesai', $errors);
    }

    /**
     * Public because it runs inside a closure in a separate process.
     */
    public static function runCommand(string $command): bool
    {
        try {
            return Artisan::call($command, str_starts_with($command, 'crawl:') ? self::CRAWL_OPTIONS : []) === 0;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    public function failed(?Throwable $e): void
    {
        if (self::isCurrent($this->runId)) {
            self::finish('failed', 'Gagal', [$e?->getMessage() ?? 'Proses berhenti']);
        }
    }

    /**
     * Ask the running job to stop after its current step. A run whose worker never started or already died stops right away.
     */
    public static function stop(): void
    {
        $status = self::current();

        if ($status['state'] !== 'running') {
            return;
        }

        isset($status['pid'])
            ? self::status(['state' => 'stopping', 'label' => 'Menghentikan setelah langkah ini selesai...'])
            : self::finish('cancelled', 'Dihentikan', $status['errors'] ?? []);
    }

    public static function stopRequested(): bool
    {
        return self::status()['state'] === 'stopping';
    }

    /**
     * Status with dead runs settled: when the worker process is gone (killed, timed out, restarted), the run is marked failed
     * instead of showing "running" forever.
     *
     * @return array<string, mixed>
     */
    public static function current(): array
    {
        $status = self::status();
        $active = in_array($status['state'], ['running', 'stopping'], true);

        // shortcut: the PID check assumes the worker runs on this machine (true for composer run dev); a separate worker server needs a heartbeat instead.
        if ($active && isset($status['pid']) && ! posix_kill($status['pid'], 0)) {
            $status = self::finish('failed', 'Proses terhenti', [...$status['errors'] ?? [], 'Worker antrean berhenti di tengah proses. Data yang sudah diambil tetap tersimpan.']);
        } elseif ($active && now()->subHours(2)->gt($status['started_at'])) {
            // Never picked up by a worker within 2 hours.
            $status = self::finish('failed', 'Proses terhenti', ['Tidak ada worker antrean yang menjalankan proses ini.']);
        }

        return [...$status, 'runs_today' => self::runsToday(), 'daily_limit' => (int) config('jember.refresh_daily_limit')];
    }

    public static function runsToday(): int
    {
        return (int) Cache::get(self::runsKey(), 0);
    }

    public static function countRun(): void
    {
        Cache::add(self::runsKey(), 0, now()->addDays(2));
        Cache::increment(self::runsKey());
    }

    private static function runsKey(): string
    {
        return 'refresh-data:runs:'.now('Asia/Jakarta')->toDateString();
    }

    public static function isRunning(): bool
    {
        return in_array(self::current()['state'], ['running', 'stopping'], true);
    }

    /**
     * Read the current status, or merge $changes into it.
     *
     * @param  array<string, mixed>|null  $changes
     * @return array<string, mixed>
     */
    public static function status(?array $changes = null): array
    {
        $status = Cache::get(self::STATUS_KEY, ['state' => 'idle']);

        if ($changes !== null) {
            $status = [...$status, ...$changes, 'total' => count(self::STEPS)];
            Cache::put(self::STATUS_KEY, $status, now()->addDay());
        }

        return $status;
    }

    /**
     * @param  list<string>  $errors
     * @return array<string, mixed>
     */
    private static function finish(string $state, string $label, array $errors): array
    {
        return self::status(['state' => $state, 'label' => $label, 'errors' => $errors, 'pid' => null, 'finished_at' => now()->toIso8601String()]);
    }

    private static function isCurrent(string $runId): bool
    {
        $status = self::status();

        return $status['state'] === 'running' && ($status['started_at'] ?? null) === $runId;
    }
}
