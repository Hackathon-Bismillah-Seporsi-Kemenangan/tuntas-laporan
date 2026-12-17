<?php

namespace App\Models;

use App\Enums\Category;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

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

    /**
     * Complaints with a map point, for the staff maps, under the same filters as the scraped reports.
     * Urgency, platform and the post status workflow do not exist for complaints, so those filters leave them out.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public static function mapPoints(array $filters): Collection
    {
        if (filled($filters['urgensi'] ?? null) || filled($filters['platform'] ?? null) || filled($filters['status'] ?? null)) {
            return collect();
        }

        return self::query()
            ->whereNotNull('latitude')
            ->when((int) ($filters['hari'] ?? 7) > 0, fn ($q) => $q->where('created_at', '>=', now()->subDays((int) ($filters['hari'] ?? 7))))
            ->when($filters['q'] ?? null, fn ($q, string $search) => $q->where(fn ($q) => $q->whereLike('landmark', "%{$search}%")->orWhereLike('description', "%{$search}%")))
            ->when($filters['kategori'] ?? null, fn ($q, string $v) => $q->where('category', $v))
            ->when($filters['kecamatan'] ?? null, fn ($q, string $v) => $q->where('kecamatan', $v))
            ->latest('id')
            ->limit(500)
            ->get()
            ->map(fn (self $report) => [
                'id' => $report->id,
                'latlng' => [(float) $report->latitude, (float) $report->longitude],
                'kecamatan' => $report->kecamatan,
                'landmark' => $report->landmark,
                'description' => str($report->description)->limit(140)->toString(),
                'category' => Category::tryFrom((string) $report->category)?->label(),
                'status' => ucfirst($report->status),
                'ago' => $report->created_at->diffForHumans(),
                'url' => route('aduan.review', ['aduan' => $report->id]),
            ]);
    }

    public function updates(): HasMany
    {
        return $this->hasMany(CitizenReportUpdate::class)->orderBy('id');
    }
}
