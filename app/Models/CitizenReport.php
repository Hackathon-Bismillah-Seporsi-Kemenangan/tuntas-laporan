<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Unguarded]
class CitizenReport extends Model
{
    // Order matters: officers may only move a report forward through this list.
    public const STATUSES = ['diterima', 'ditinjau', 'ditangani', 'selesai'];

    // The email is only used to notify the citizen, never shown in lists or API output.
    protected $hidden = ['email'];

    protected function casts(): array
    {
        return ['email' => 'encrypted'];
    }

    public function updates(): HasMany
    {
        return $this->hasMany(CitizenReportUpdate::class)->orderBy('id');
    }
}
