<?php

use App\Services\Privacy;

it('masks handles, phone numbers and NIK', function (string $text, string $masked) {
    expect(Privacy::mask($text))->toBe($masked);
})->with([
    ['lapor @wadul.guse min', 'lapor @[pengguna] min'],
    ['hubungi 0812-3456-7890 ya', 'hubungi [nomor HP] ya'],
    ['wa +6281234567890', 'wa [nomor HP]'],
    ['NIK 3509123456789012 hilang', 'NIK [NIK] hilang'],
    ['email warga@gmail.com tetap', 'email warga@gmail.com tetap'],
    ['jalan rusak 3 bulan', 'jalan rusak 3 bulan'],
]);
