<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

/**
 * Raw crawled post. The only table allowed to hold the raw author handle.
 */
#[Unguarded]
#[WithoutTimestamps]
class RawPost extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'posted_at' => 'datetime',
            'crawled_at' => 'datetime',
            'raw' => 'array',
            'processed' => 'boolean',
        ];
    }
}
