<?php

namespace App\Models;

use App\Enums\Category;
use App\Enums\PostStatus;
use App\Enums\Urgency;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Number;

/**
 * Classified citizen report, safe to show on the dashboard.
 */
#[Unguarded]
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => Category::class,
            'urgency' => Urgency::class,
            'status' => PostStatus::class,
            'posted_at' => 'datetime',
            'confidence' => 'float',
        ];
    }

    /**
     * @return BelongsTo<RawPost, $this>
     */
    public function rawPost(): BelongsTo
    {
        return $this->belongsTo(RawPost::class);
    }

    /**
     * Like count in Indonesian short form, e.g. 1,2 rb.
     */
    public function likesLabel(): string
    {
        return match (true) {
            $this->likes >= 1_000_000 => Number::format($this->likes / 1_000_000, maxPrecision: 1, locale: 'id').' jt',
            $this->likes >= 1_000 => Number::format($this->likes / 1_000, maxPrecision: 1, locale: 'id').' rb',
            default => (string) $this->likes,
        };
    }

    /**
     * Apply the dashboard filters from the query string.
     *
     * @param  Builder<Post>  $query
     * @param  array<string, mixed>  $filters
     */
    #[Scope]
    protected function applyFilters(Builder $query, array $filters): void
    {
        $query
            ->when((int) ($filters['hari'] ?? 7) > 0, fn (Builder $q) => $q->where('posted_at', '>=', now()->subDays((int) ($filters['hari'] ?? 7))))
            ->when($filters['q'] ?? null, fn (Builder $q, string $search) => $q->where(fn (Builder $q) => $q
                ->whereLike('title', "%{$search}%")
                ->orWhereLike('text_masked', "%{$search}%")))
            ->when($filters['kategori'] ?? null, fn (Builder $q, string $v) => $q->where('category', $v))
            ->when($filters['kecamatan'] ?? null, fn (Builder $q, string $v) => $q->where('kecamatan', $v))
            ->when($filters['urgensi'] ?? null, fn (Builder $q, string $v) => $q->where('urgency', (int) $v))
            ->when($filters['platform'] ?? null, fn (Builder $q, string $v) => $q->where('platform', $v))
            ->when($filters['status'] ?? null, fn (Builder $q, string $v) => $q->where('status', $v));
    }
}
