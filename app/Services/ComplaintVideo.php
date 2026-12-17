<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ComplaintVideo
{
    // Longest accepted clip; anything longer is rejected before compression.
    public const MAX_SECONDS = 60;

    public static function store(UploadedFile $file): string
    {
        $input = $file->getRealPath();
        $output = tempnam(sys_get_temp_dir(), 'aduan-video-').'.mp4';

        try {
            $duration = self::duration($input);
            if ($duration !== null && $duration > self::MAX_SECONDS) {
                throw ValidationException::withMessages(['video' => 'Durasi video maksimal 60 detik.']);
            }

            // Re-encode to 720p H.264/AAC, drop metadata (EXIF/GPS), and enable faststart
            // so the browser can start playing before the whole file is downloaded.
            $result = Process::timeout(180)->run([
                'ffmpeg', '-y', '-i', $input,
                '-vf', "scale=w='min(1280,iw)':h='min(720,ih)':force_original_aspect_ratio=decrease:force_divisible_by=2",
                '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '28',
                '-c:a', 'aac', '-b:a', '96k',
                '-movflags', '+faststart', '-map_metadata', '-1',
                $output,
            ]);

            if (! $result->successful() || ! is_file($output) || filesize($output) === 0) {
                throw ValidationException::withMessages(['video' => 'Video tidak dapat diproses. Pilih video lain.']);
            }

            $path = 'aduan/'.Str::uuid().'.mp4';
            if (! Storage::disk('local')->put($path, (string) file_get_contents($output))) {
                throw ValidationException::withMessages(['video' => 'Video gagal disimpan. Coba kirim kembali.']);
            }

            return $path;
        } catch (ValidationException $error) {
            throw $error;
        } catch (Throwable) {
            // ffmpeg missing or crashed: reject just this upload, never the whole pipeline.
            throw ValidationException::withMessages(['video' => 'Video tidak dapat diproses di server. Kirim aduan tanpa video atau hubungi petugas.']);
        } finally {
            @unlink($output);
        }
    }

    private static function duration(string $path): ?float
    {
        $result = Process::timeout(30)->run([
            'ffprobe', '-v', 'error', '-show_entries', 'format=duration',
            '-of', 'default=noprint_wrappers=1:nokey=1', $path,
        ]);

        return $result->successful() && is_numeric(trim($result->output()))
            ? (float) trim($result->output())
            : null;
    }
}
