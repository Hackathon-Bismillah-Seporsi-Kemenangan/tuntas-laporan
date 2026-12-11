<?php

namespace App\Models;

use App\Enums\Category;
use App\Enums\PostStatus;
use App\Enums\Urgency;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Open reports with the same category and kecamatan, followed up together.
 */
#[Unguarded]
class Issue extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => Category::class,
            'status' => PostStatus::class,
        ];
    }

    /**
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    /**
     * @return HasMany<IssueNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(IssueNote::class)->latest('id');
    }

    /**
     * Issues with reports in the last $days days (0 = all time), with report count, platform count,
     * highest urgency and latest report time over that period. Highest urgency first.
     *
     * @param  Builder<Issue>  $query
     */
    #[Scope]
    protected function withStats(Builder $query, int $days): void
    {
        $inPeriod = fn (Builder $q) => $q->approved()
            ->when($days > 0, fn (Builder $q) => $q->where('posted_at', '>=', now()->subDays($days)));

        $query->whereHas('posts', $inPeriod)
            ->withCount(['posts as reports_count' => $inPeriod])
            ->withCount(['posts as platforms_count' => fn (Builder $q) => $inPeriod($q)->select(DB::raw('count(distinct platform)'))])
            ->withMax(['posts as max_urgency' => $inPeriod], 'urgency')
            ->withMin(['posts as first_posted_at' => fn (Builder $q) => $q->approved()], 'posted_at')
            ->withMax(['posts as last_posted_at' => $inPeriod], 'posted_at')
            ->orderByDesc('max_urgency')
            ->orderByDesc('reports_count');
    }

    public function urgency(): Urgency
    {
        return Urgency::from((int) $this->max_urgency);
    }

    public function code(): string
    {
        return 'IS-'.str_pad((string) $this->id, 3, '0', STR_PAD_LEFT);
    }
}
