<?php

namespace App\Enums;

enum PostStatus: string
{
    case Baru = 'baru';
    case Diteruskan = 'diteruskan';
    case Ditangani = 'ditangani';
    case Selesai = 'selesai';

    public function label(): string
    {
        return $this->name;
    }
}
