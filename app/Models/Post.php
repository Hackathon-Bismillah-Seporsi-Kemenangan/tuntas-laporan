<?php

namespace App\Models;

use App\Enums\Category;
use App\Enums\PostStatus;
use App\Enums\ReviewStatus;
use App\Enums\Urgency;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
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
            'review_status' => ReviewStatus::class,
            'trending_video' => 'boolean',
            'posted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'confidence' => 'float',
            'authenticity' => 'float',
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
     * @return BelongsTo<Issue, $this>
     */
    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Reports approved for dashboard display.
     *
     * @param  Builder<Post>  $query
     */
    #[Scope]
    protected function approved(Builder $query): void
    {
        $query->where('review_status', ReviewStatus::Approved);
    }

    /**
     * Like count in Indonesian short form, e.g. 1,2 rb.
     */
    public function countLabel(string $metric): ?string
    {
        // Views and shares exist only on the source post; likes and comments are also copied onto the report.
        $count = $this->relationLoaded('rawPost') ? ($this->rawPost?->{$metric} ?? $this->getAttribute($metric)) : $this->getAttribute($metric);

        return match (true) {
            $count === null => null,
            $count >= 1_000_000 => Number::format($count / 1_000_000, maxPrecision: 1, locale: 'id').' jt',
            $count >= 1_000 => Number::format($count / 1_000, maxPrecision: 1, locale: 'id').' rb',
            default => (string) $count,
        };
    }

    /**
     * One map marker per kecamatan: report count, highest urgency, most reported category, and the most urgent report for the popup.
     *
     * @param  Builder<Post>  $query
     * @return Collection<int, array<string, mixed>>
     */
    public static function kecamatanMarkers(Builder $query): Collection
    {
        $coordinates = config('jember.kecamatan');

        // shortcut: loads located reports into PHP to group them; fine for thousands of rows, move to SQL window functions beyond that.
        return (clone $query)
            ->whereNotNull('kecamatan')
            ->orderByDesc('urgency')->orderByDesc('posted_at')
            ->get(['id', 'title', 'category', 'urgency', 'kecamatan', 'desa', 'location_precision', 'platform', 'posted_at'])
            ->groupBy('kecamatan')
            ->map(fn (Collection $posts, string $kecamatan) => [
                'kecamatan' => $kecamatan,
                'total' => $posts->count(),
                'color' => $posts->first()->urgency->hex(),
                // One map badge per urgency level present, most urgent first.
                'urgencies' => $posts->groupBy(fn (Post $post) => $post->urgency->value)
                    ->map(fn (Collection $group) => [
                        'label' => $group->first()->urgency->value.' '.$group->first()->urgency->label(),
                        'color' => $group->first()->urgency->hex(),
                        'total' => $group->count(),
                    ])->values(),
                'latlng' => $coordinates[$kecamatan],
                'most_category' => $posts->countBy(fn (Post $post) => $post->category->label())->sortDesc()->keys()->first(),
                'top' => [
                    'id' => $posts->first()->id,
                    'title' => $posts->first()->title,
                    'category' => $posts->first()->category->label(),
                    'urgency' => $posts->first()->urgency->value.' '.$posts->first()->urgency->label(),
                    'place' => $kecamatan.($posts->first()->desa ? ' · Desa '.$posts->first()->desa : ''),
                    'precision' => $posts->first()->location_precision,
                    'platform' => config('jember.platforms')[$posts->first()->platform] ?? $posts->first()->platform,
                    'ago' => $posts->first()->posted_at->diffForHumans(),
                ],
            ])
            ->values();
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
