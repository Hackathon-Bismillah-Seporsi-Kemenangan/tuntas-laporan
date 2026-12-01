<?php

namespace App\Enums;

enum Urgency: int
{
    case Darurat = 5;
    case Tinggi = 4;
    case Sedang = 3;
    case Rendah = 2;
    case Saran = 1;

    public function label(): string
    {
        return $this->name;
    }

    /**
     * Hex color, shared by list badges and map markers.
     */
    public function hex(): string
    {
        return match ($this) {
            self::Darurat => '#b91c1c',
            self::Tinggi => '#ef4444',
            self::Sedang => '#f97316',
            self::Rendah => '#eab308',
            self::Saran => '#9ca3af',
        };
    }
}
