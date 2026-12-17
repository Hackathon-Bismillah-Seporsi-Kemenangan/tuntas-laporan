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
     * One 0–1 score for how far to trust the report: the weaker of the AI's classification confidence and its
     * content authenticity estimate, so a likely hoax is never averaged up by a confident classification.
     */
    public function validationScore(): ?float
    {
        $scores = array_filter([$this->confidence, $this->authenticity], fn (?float $score) => $score !== null);

        return $scores ? min($scores) : null;
    }

    /**
     * Like count in Indonesian short form, e.g. 1,2 rb.
     */
    public function countLabel(string $metric): ?string
    {
        // Metrics live on the crawled post, refreshed on every crawl.
        $count = $this->rawPost?->{$metric};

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
     * One map point per report, each with its own urgency and validation score. `latlng` is the report's own point,
     * or null when only its kecamatan is known (the map then places it close around the kecamatan center).
     *
     * @param  Builder<Post>  $query
     * @return Collection<int, array<string, mixed>>
     */
    public static function mapPoints(Builder $query): Collection
    {
        // shortcut: at most 1000 points, most urgent first; past that the map needs server-side tiling or clustering.
        return (clone $query)
            ->whereNotNull('kecamatan')
            ->orderByDesc('urgency')->orderByDesc('posted_at')
            ->limit(1000)
            ->get(['id', 'title', 'category', 'urgency', 'kecamatan', 'desa', 'latitude', 'longitude', 'location_precision', 'platform', 'posted_at', 'confidence', 'authenticity'])
            ->map(fn (Post $post) => [
                'id' => $post->id,
                'kecamatan' => $post->kecamatan,
                'latlng' => $post->latitude !== null ? [(float) $post->latitude, (float) $post->longitude] : null,
                'level' => $post->urgency->value,
                'color' => $post->urgency->hex(),
                'title' => $post->title,
                'category' => $post->category->label(),
                'urgency' => $post->urgency->value.' '.$post->urgency->label(),
                'place' => $post->kecamatan.($post->desa ? ' · Desa '.$post->desa : ''),
                'precision' => $post->latitude !== null ? 'Titik lokasi dari data laporan' : "Lokasi perkiraan (tingkat {$post->location_precision})",
                'score' => ($score = $post->validationScore()) !== null ? (int) round($score * 100) : null,
                'platform' => config('jember.platforms')[$post->platform] ?? $post->platform,
                'ago' => $post->posted_at->diffForHumans(),
            ]);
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
