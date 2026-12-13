<?php

namespace App\Services;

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

        // Re-encode pixels only. The original filename, EXIF and GPS never enter storage.
        $image = @imagecreatefromstring($file->get());
        if (! $image) {
            throw ValidationException::withMessages(['photo' => 'Foto tidak dapat dibaca. Pilih gambar lain.']);
        }
        $width = imagesx($image);
        $height = imagesy($image);
        // Shrink to 1600px on the longest side (never enlarge) before storing.
        $scale = min(1, 1600 / max($width, $height));
        $preview = imagescale($image, max(1, (int) ($scale * $width)), max(1, (int) ($scale * $height)));
        ob_start();
        $encoded = $preview && imagejpeg($preview, null, 82);
        $bytes = ob_get_clean();
        $path = 'aduan/'.Str::uuid().'.jpg';
        if (! $encoded || ! $bytes || ! Storage::disk('local')->put($path, $bytes)) {
            throw new RuntimeException('Gagal menyimpan foto aduan.');
        }

        return $path;
    }
}
