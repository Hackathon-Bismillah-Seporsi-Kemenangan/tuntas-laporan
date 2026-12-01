<?php

namespace App\Enums;

/**
 * Starter complaint categories. Replace with the final taxonomy once the team agrees on it.
 */
enum Category: string
{
    case JalanJembatan = 'jalan_jembatan';
    case BanjirBencana = 'banjir_bencana';
    case AirBersih = 'air_bersih';
    case SampahLingkungan = 'sampah_lingkungan';
    case Kesehatan = 'kesehatan';
    case LayananPublik = 'layanan_publik';
    case KetertibanUmum = 'ketertiban_umum';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::JalanJembatan => 'Jalan & Jembatan',
            self::BanjirBencana => 'Banjir & Bencana',
            self::AirBersih => 'Air Bersih',
            self::SampahLingkungan => 'Sampah & Lingkungan',
            self::Kesehatan => 'Kesehatan',
            self::LayananPublik => 'Layanan Publik',
            self::KetertibanUmum => 'Ketertiban Umum',
            self::Lainnya => 'Lainnya',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::JalanJembatan => 'construction',
            self::BanjirBencana => 'waves',
            self::AirBersih => 'droplets',
            self::SampahLingkungan => 'trash',
            self::Kesehatan => 'heart-pulse',
            self::LayananPublik => 'landmark',
            self::KetertibanUmum => 'shield',
            self::Lainnya => 'tag',
        };
    }

    /**
     * Tailwind text + background classes for the category chip.
     */
    public function color(): string
    {
        return match ($this) {
            self::JalanJembatan => 'text-violet-700 bg-violet-50',
            self::BanjirBencana => 'text-blue-700 bg-blue-50',
            self::AirBersih => 'text-cyan-700 bg-cyan-50',
            self::SampahLingkungan => 'text-green-700 bg-green-50',
            self::Kesehatan => 'text-rose-700 bg-rose-50',
            self::LayananPublik => 'text-amber-700 bg-amber-50',
            self::KetertibanUmum => 'text-slate-700 bg-slate-100',
            self::Lainnya => 'text-gray-700 bg-gray-100',
        };
    }
}
