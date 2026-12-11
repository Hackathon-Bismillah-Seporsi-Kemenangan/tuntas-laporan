<?php

namespace App\Console\Commands;

use App\Enums\Category;
use App\Enums\PostStatus;
use App\Enums\ReviewStatus;
use App\Enums\Urgency;
use App\Jobs\RefreshData;
use App\Models\Post;
use App\Models\RawPost;
use App\Services\Llm;
use App\Services\Privacy;
use App\Services\VideoDecision;
use App\Services\VideoTrend;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

#[Signature('pipeline:classify
    {--limit=0 : Max raw posts to process, 0 for all}
    {--batch=10 : Posts per LLM call}')]
#[Description('Classify unprocessed raw_posts with the LLM and store complaints in posts')]
class ClassifyPosts extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(Llm $llm, VideoTrend $trend, VideoDecision $videoDecision): int
    {
        if (blank(config('jember.author_hash_salt'))) {
            $this->error('AUTHOR_HASH_SALT is not set in .env');

            return self::FAILURE;
        }

        $limit = (int) $this->option('limit');
        $unprocessed = RawPost::where('processed', false)->orderBy('id')->get();
        $parents = RawPost::whereIn('platform_post_id', $unprocessed->pluck('parent_post_id')->filter())->get()->keyBy(fn (RawPost $p) => $p->platform.':'.$p->platform_post_id);
        [$eligible, $waiting] = $unprocessed->partition(fn (RawPost $raw) => $this->eligibleForClassification($raw, $parents, $trend));
        // Emoji-only and very short texts carry no complaint; skip them without an LLM call.
        [$substantive, $tooShort] = $eligible->partition(fn (RawPost $p) => preg_match_all('/\p{L}/u', Privacy::mask($p->text)) >= 12);
        $candidates = $limit > 0 ? $substantive->take($limit) : $substantive;
        [$system, $schema] = [$this->systemPrompt(), $this->schema()];
        $cacheVersion = hash('sha256', $system.json_encode($schema));
        $stats = ['complaints' => 0, 'skipped' => $tooShort->count(), 'waiting_for_trend' => $waiting->count(), 'not_complaint' => 0, 'missing' => 0];
        RawPost::whereKey($tooShort->modelKeys())->update(['processed' => true]);

        $bar = $this->output->createProgressBar($candidates->count());

        // A 9B model misjudges a post depending on its batch neighbors, so posts go one per call. Comments are short and many, so they stay batched.
        [$comments, $posts] = $candidates->partition(fn (RawPost $p) => $p->media_type === 'comment');
        $batches = $posts->chunk(1)->concat($comments->chunk(max(1, (int) $this->option('batch'))));

        foreach ($batches as $batch) {
            // "Hentikan proses" on the dashboard; the rest stays pending for the next run.
            if (RefreshData::stopRequested()) {
                $bar->clear();
                $this->warn('Stopped from the dashboard. Unprocessed posts stay pending.');

                break;
            }

            $keys = $batch->mapWithKeys(fn (RawPost $raw) => [$raw->id => $this->cacheKey($raw, $parents, $cacheVersion)]);
            $cached = DB::table('classification_cache')->whereIn('key', $keys->values()->unique()->all())
                ->pluck('result', 'key')->map(fn (string $json) => json_decode($json, true))->filter(fn ($result) => is_array($result));
            $uncached = $batch->filter(fn (RawPost $raw) => ! $cached->has($keys[$raw->id]))
                ->unique(fn (RawPost $raw) => $keys[$raw->id]);

            try {
                $llmResults = $uncached->isEmpty() ? collect() : collect($llm->json($system, $this->userPrompt($uncached, $parents), $schema)['items'] ?? [])->keyBy('id');
            } catch (Throwable $e) {
                $bar->clear();
                $this->error('LLM call failed, stopping. Unprocessed posts stay pending: '.$e->getMessage());
                $this->table(array_keys($stats), [$stats]);

                return self::FAILURE;
            }

            $newResults = $uncached->mapWithKeys(function (RawPost $raw) use ($keys, $llmResults) {
                $result = $llmResults->get($raw->id);

                return is_array($result) && is_bool($result['is_complaint'] ?? null)
                    ? [$keys[$raw->id] => $this->cacheResult($result)] : [];
            });

            DB::transaction(function () use ($batch, $keys, $cached, $newResults, $videoDecision, &$stats) {
                if ($newResults->isNotEmpty()) {
                    DB::table('classification_cache')->insertOrIgnore($newResults
                        ->map(fn (array $result, string $key) => ['key' => $key, 'result' => json_encode($result)])
                        ->values()->all());
                }

                foreach ($batch as $raw) {
                    $key = $keys[$raw->id];
                    $result = $cached->get($key) ?? $newResults->get($key);

                    if (! $result) {
                        $stats['missing']++;

                        continue; // Retried on the next run.
                    }

                    if ($result['is_complaint'] ?? false) {
                        $attributes = $this->post($raw, $result);
                        $existing = Post::where('raw_post_id', $raw->id)->first();

                        if ($existing) {
                            unset($attributes['status']);
                            $existing->update([...$attributes, 'issue_id' => null, 'reviewed_by' => null,
                                'reviewed_at' => null, 'review_note' => null]);
                            $post = $existing;
                        } else {
                            $post = Post::create($attributes);
                        }

                        if ($raw->media_type === 'video') {
                            $videoDecision->decide($post, $raw);
                        }

                        $stats['complaints']++;
                    } else {
                        Post::where('raw_post_id', $raw->id)->delete();
                        $stats['not_complaint']++;
                    }

                    $raw->update(['processed' => true]);
                }
            });

            $bar->advance($batch->count());
        }

        $bar->finish();
        $this->newLine(2);
        $this->table(array_keys($stats), [$stats]);

        return $this->call('pipeline:cluster');
    }

    /**
     * Keep low-attention videos and their comments unprocessed so a later crawl can promote them.
     *
     * @param  Collection<string, RawPost>  $parents
     */
    private function eligibleForClassification(RawPost $raw, Collection $parents, VideoTrend $trend): bool
    {
        if ($raw->media_type === 'video') {
            return $trend->qualifies($raw->platform, $raw->views, $raw->comments, $raw->shares, $raw->likes);
        }

        if ($raw->media_type !== 'comment' || ! $raw->parent_post_id) {
            return true;
        }

        $parent = $parents->get($raw->platform.':'.$raw->parent_post_id);

        if (! $parent) {
            return $raw->platform !== 'tiktok'; // TikTok comments always belong to a video.
        }

        return $parent->media_type !== 'video'
            || $trend->qualifies($parent->platform, $parent->views, $parent->comments, $parent->shares, $parent->likes);
    }

    /**
     * Validate the LLM answer: anything outside the allowed lists falls back instead of failing the batch.
     *
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function post(RawPost $raw, array $result): array
    {
        $kecamatan = collect(array_keys(config('jember.kecamatan')))
            ->first(fn (string $name) => strcasecmp($name, (string) ($result['kecamatan'] ?? '')) === 0);
        $desa = $kecamatan && filled($result['desa'] ?? null) ? Str::of($result['desa'])->replaceStart('Desa ', '')->title()->limit(100)->value() : null;
        $text = Privacy::mask($raw->text);

        return [
            'raw_post_id' => $raw->id,
            'platform' => $raw->platform,
            'author_hash' => Privacy::authorHash($raw->author_handle),
            'title' => Str::limit(Privacy::mask(filled($result['title'] ?? null) ? $result['title'] : $text), 150),
            'summary' => Str::limit(Privacy::mask(filled($result['summary'] ?? null) ? $result['summary'] : ($result['title'] ?? $text)), 500),
            'text_masked' => $text,
            'category' => Category::tryFrom((string) ($result['category'] ?? '')) ?? Category::Lainnya,
            'urgency' => Urgency::tryFrom((int) ($result['urgency'] ?? 0)) ?? Urgency::Sedang,
            'status' => PostStatus::Baru,
            'review_status' => ReviewStatus::Pending,
            'kecamatan' => $kecamatan,
            'desa' => $desa,
            'location_precision' => $kecamatan ? ($desa ? 'desa' : 'kecamatan') : null,
            'opd' => in_array($result['opd'] ?? null, config('jember.opd'), true) ? $result['opd'] : null,
            'likes' => $raw->likes ?? 0,
            'comments' => $raw->comments ?? 0,
            'confidence' => is_numeric($result['confidence'] ?? null)
                && (float) $result['confidence'] >= 0 && (float) $result['confidence'] <= 1
                    ? (float) $result['confidence'] : null,
            'posted_at' => $raw->posted_at ?? $raw->crawled_at,
        ];
    }

    private function systemPrompt(): string
    {
        return strtr(file_get_contents(resource_path('prompts/classify.md')), [
            '{categories}' => collect(Category::cases())->map(fn (Category $c) => "  - {$c->value}: {$c->label()}")->join("\n"),
            '{kecamatan}' => '  '.implode(', ', array_keys(config('jember.kecamatan'))),
            '{opd}' => collect(config('jember.opd'))->map(fn (string $opd) => "  - {$opd}")->join("\n"),
        ]);
    }

    /**
     * @param  Collection<string, RawPost>  $parents
     */
    private function cacheKey(RawPost $raw, Collection $parents, string $version): string
    {
        $input = $this->classificationInput($raw, $parents);
        unset($input['id']);

        return hash('sha256', $version.json_encode($input, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function cacheResult(array $result): array
    {
        return [
            'is_complaint' => $result['is_complaint'],
            'title' => Privacy::mask(is_string($result['title'] ?? null) ? $result['title'] : null),
            'summary' => Privacy::mask(is_string($result['summary'] ?? null) ? $result['summary'] : null),
            'category' => is_string($result['category'] ?? null) ? $result['category'] : null,
            'urgency' => is_numeric($result['urgency'] ?? null) ? (int) $result['urgency'] : null,
            'kecamatan' => is_string($result['kecamatan'] ?? null) ? $result['kecamatan'] : null,
            'desa' => is_string($result['desa'] ?? null) ? $result['desa'] : null,
            'opd' => is_string($result['opd'] ?? null) ? $result['opd'] : null,
            'confidence' => $result['confidence'] ?? null,
        ];
    }

    /**
     * @param  Collection<string, RawPost>  $parents
     * @return array<string, mixed>
     */
    private function classificationInput(RawPost $raw, Collection $parents): array
    {
        $location = $raw->raw['locationMeta']['address'] ?? $raw->raw['locationName'] ?? null;

        return array_filter([
            'id' => $raw->id,
            'jenis' => $raw->media_type === 'comment' ? 'komentar' : 'postingan',
            'teks' => Str::limit(Privacy::mask($raw->text), 1000),
            'konteks' => $raw->parent_post_id
                ? Str::limit(Privacy::mask($parents->get($raw->platform.':'.$raw->parent_post_id)?->text), 300)
                : null,
            'lokasi_tag' => Privacy::mask(is_string($location) ? $location : null),
        ]);
    }

    /**
     * @param  Collection<int, RawPost>  $batch
     * @param  Collection<string, RawPost>  $parents
     */
    private function userPrompt(Collection $batch, Collection $parents): string
    {
        $items = $batch->map(fn (RawPost $raw) => $this->classificationInput($raw, $parents))->values();

        return "Klasifikasikan item berikut:\n".json_encode($items, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    /**
     * @return array<string, mixed>
     */
    private function schema(): array
    {
        $nullableEnum = fn (array $values) => ['anyOf' => [['type' => 'string', 'enum' => $values], ['type' => 'null']]];

        return [
            'type' => 'object',
            'properties' => [
                'items' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'is_complaint' => ['type' => 'boolean'],
                            'title' => ['type' => 'string'],
                            'summary' => ['type' => 'string'],
                            'category' => ['type' => 'string', 'enum' => array_column(Category::cases(), 'value')],
                            'urgency' => ['type' => 'integer', 'enum' => array_column(Urgency::cases(), 'value')],
                            'kecamatan' => $nullableEnum(array_keys(config('jember.kecamatan'))),
                            'desa' => ['type' => ['string', 'null']],
                            'opd' => $nullableEnum(config('jember.opd')),
                            'confidence' => ['type' => 'number'],
                        ],
                        'required' => ['id', 'is_complaint', 'title', 'summary', 'category', 'urgency', 'kecamatan', 'desa', 'opd', 'confidence'],
                    ],
                ],
            ],
            'required' => ['items'],
        ];
    }
}
