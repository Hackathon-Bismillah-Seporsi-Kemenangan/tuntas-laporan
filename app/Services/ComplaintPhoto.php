<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ComplaintPhoto
{
    public static function store(UploadedFile $file): string
    {
        if (! function_exists('imagecreatefromstring')) {
            throw ValidationException::withMessages(['photo' => 'Foto belum dapat diproses. Hapus foto untuk mengirim aduan teks.']);
        }

        $original = $file->get();

        // Re-encode pixels only. The original filename, EXIF and GPS never enter storage.
        $image = @imagecreatefromstring($original);
        if (! $image) {
            throw ValidationException::withMessages(['photo' => 'Foto tidak dapat dibaca. Pilih gambar lain.']);
        }

        // Phones store rotation in EXIF, not in the pixels; GD ignores it, so apply it here.
        $image = self::orient($image, $original);

        $width = imagesx($image);
        $height = imagesy($image);
        // Shrink to 1600px on the longest side (never enlarge) before storing.
        $scale = min(1, 1600 / max($width, $height));
        $preview = imagescale($image, max(1, (int) ($scale * $width)), max(1, (int) ($scale * $height)));

        // WebP is the same picture in fewer bytes; fall back to JPEG on builds without it.
        $webp = function_exists('imagewebp');
        ob_start();
        $encoded = $preview && ($webp ? imagewebp($preview, null, 80) : imagejpeg($preview, null, 82));
        $bytes = ob_get_clean();
        $path = 'aduan/'.Str::uuid().($webp ? '.webp' : '.jpg');
        if (! $encoded || ! $bytes || ! Storage::disk('local')->put($path, $bytes)) {
            throw new RuntimeException('Gagal menyimpan foto aduan.');
        }

        return $path;
    }

    /**
     * Rotate the image according to its EXIF orientation (JPEG only; PNG has none).
     */
    private static function orient(GdImage $image, string $bytes): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }
}
