<?php

namespace App\Console\Commands;

use App\Enums\Category;
use App\Enums\PostStatus;
use App\Enums\Urgency;
use App\Jobs\RefreshData;
use App\Models\Post;
use App\Models\RawPost;
use App\Services\Llm;
use App\Services\Privacy;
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
    public function handle(Llm $llm): int
    {
        if (blank(config('jember.author_hash_salt'))) {
            $this->error('AUTHOR_HASH_SALT is not set in .env');

            return self::FAILURE;
        }

        $limit = (int) $this->option('limit');
        $pending = RawPost::where('processed', false)->orderBy('id')->when($limit > 0, fn ($q) => $q->limit($limit))->get();
        $parents = RawPost::whereIn('platform_post_id', $pending->pluck('parent_post_id')->filter())->get()->keyBy(fn (RawPost $p) => $p->platform.':'.$p->platform_post_id);
        [$system, $schema] = [$this->systemPrompt(), $this->schema()];
        $stats = ['complaints' => 0, 'skipped' => 0, 'not_complaint' => 0, 'missing' => 0];

        // Emoji-only and very short texts carry no complaint; skip them without an LLM call.
        [$candidates, $tooShort] = $pending->partition(fn (RawPost $p) => preg_match_all('/\p{L}/u', Privacy::mask($p->text)) >= 12);
        RawPost::whereKey($tooShort->modelKeys())->update(['processed' => true]);
        $stats['skipped'] = $tooShort->count();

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

            try {
                $results = collect($llm->json($system, $this->userPrompt($batch, $parents), $schema)['items'] ?? [])->keyBy('id');
            } catch (Throwable $e) {
                $bar->clear();
                $this->error('LLM call failed, stopping. Unprocessed posts stay pending: '.$e->getMessage());
                $this->table(array_keys($stats), [$stats]);

                return self::FAILURE;
            }

            DB::transaction(function () use ($batch, $results, &$stats) {
                foreach ($batch as $raw) {
                    $result = $results->get($raw->id);

                    if (! $result) {
                        $stats['missing']++;

                        continue; // Retried on the next run.
                    }

                    if ($result['is_complaint'] ?? false) {
                        Post::create($this->post($raw, $result));
                        $stats['complaints']++;
                    } else {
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
            'text_masked' => $text,
            'category' => Category::tryFrom((string) ($result['category'] ?? '')) ?? Category::Lainnya,
            'urgency' => Urgency::tryFrom((int) ($result['urgency'] ?? 0)) ?? Urgency::Sedang,
            'status' => PostStatus::Baru,
            'kecamatan' => $kecamatan,
            'desa' => $desa,
            'location_precision' => $kecamatan ? ($desa ? 'desa' : 'kecamatan') : null,
            'opd' => in_array($result['opd'] ?? null, config('jember.opd'), true) ? $result['opd'] : null,
            'likes' => $raw->likes ?? 0,
            'comments' => $raw->comments ?? 0,
            'confidence' => is_numeric($result['confidence'] ?? null) ? max(0, min(1, (float) $result['confidence'])) : null,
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
     * @param  Collection<int, RawPost>  $batch
     * @param  Collection<string, RawPost>  $parents
     */
    private function userPrompt(Collection $batch, Collection $parents): string
    {
        $items = $batch->map(fn (RawPost $raw) => array_filter([
            'id' => $raw->id,
            'jenis' => $raw->media_type === 'comment' ? 'komentar' : 'postingan',
            'teks' => Str::limit(Privacy::mask($raw->text), 1000),
            'konteks' => $raw->parent_post_id
                ? Str::limit(Privacy::mask($parents->get($raw->platform.':'.$raw->parent_post_id)?->text), 300)
                : null,
            'lokasi_tag' => $raw->raw['locationMeta']['address'] ?? $raw->raw['locationName'] ?? null,
        ]))->values();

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
                            'category' => ['type' => 'string', 'enum' => array_column(Category::cases(), 'value')],
                            'urgency' => ['type' => 'integer', 'enum' => array_column(Urgency::cases(), 'value')],
                            'kecamatan' => $nullableEnum(array_keys(config('jember.kecamatan'))),
                            'desa' => ['type' => ['string', 'null']],
                            'opd' => $nullableEnum(config('jember.opd')),
                            'confidence' => ['type' => 'number'],
                        ],
                        'required' => ['id', 'is_complaint', 'title', 'category', 'urgency', 'kecamatan', 'desa', 'opd', 'confidence'],
                    ],
                ],
            ],
            'required' => ['items'],
        ];
    }
}
