<?php

namespace App\Services;

class Privacy
{
    /**
     * Mask handles, phone numbers and NIK before text is shown on the dashboard.
     */
    public static function mask(?string $text): string
    {
        return preg_replace(
            [
                '/(?<![\w.])@[\w.]+/u',           // @username
                '/(?<!\d)(\+?62|0)8[\d\s-]{7,13}\d/', // 08xx / +628xx phone numbers
                '/(?<!\d)\d{16}(?!\d)/',            // 16-digit NIK
            ],
            ['@[pengguna]', '[nomor HP]', '[NIK]'],
            (string) $text,
        );
    }

    public static function authorHash(?string $handle): ?string
    {
        return $handle === null ? null : hash('sha256', config('jember.author_hash_salt').'|'.mb_strtolower($handle));
    }
}
