<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * "Perbarui" button: crawl every platform, then classify and group the new posts.
 * Progress lives in the cache so the page can poll it.
 */
class RefreshData implements ShouldQueue
{
    use Queueable;

    public const STATUS_KEY = 'refresh-data:status';

    // Small runs keep Apify cost (about $1 per click) and each sync call well under its 300s limit.
    public const STEPS = [
        ['crawl:tiktok', 'Mengambil data TikTok'],
        ['crawl:instagram', 'Mengambil data Instagram'],
        ['crawl:threads', 'Mengambil data Threads'],
        ['pipeline:classify', 'Mengklasifikasi laporan dengan AI'],
    ];

    private const CRAWL_OPTIONS = ['--limit' => 10, '--comments' => 10, '--days' => 7];

    // A paid crawl must never run twice because of a retry.
    public int $tries = 1;

    // Crawls take about 8 minutes, classification up to 40 on the slow Ollama laptop.
    public int $timeout = 3600;

    public function handle(): void
    {
        $errors = [];

        foreach (self::STEPS as $index => [$command, $label]) {
            self::status(['state' => 'running', 'step' => $index + 1, 'label' => $label, 'errors' => $errors]);

            try {
                $exitCode = Artisan::call($command, str_starts_with($command, 'crawl:') ? self::CRAWL_OPTIONS : []);
                $failed = $exitCode !== 0;
            } catch (Throwable $e) {
                report($e);
                $failed = true;
            }

            // One platform failing should not stop the others.
            if ($failed) {
                $errors[] = $label.' gagal';
            }
        }

        self::status(['state' => 'done', 'step' => count(self::STEPS), 'label' => 'Selesai', 'errors' => $errors, 'finished_at' => now()->toIso8601String()]);
    }

    public function failed(?Throwable $e): void
    {
        self::status(['state' => 'failed', 'label' => 'Gagal', 'errors' => [$e?->getMessage() ?? 'Proses berhenti'], 'finished_at' => now()->toIso8601String()]);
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
     * Running and not stale. A worker that died mid-run leaves "running" behind; after 2 hours it no longer blocks a new run.
     */
    public static function isRunning(): bool
    {
        $status = self::status();

        return $status['state'] === 'running' && now()->subHours(2)->lt($status['started_at'] ?? now());
    }
}
