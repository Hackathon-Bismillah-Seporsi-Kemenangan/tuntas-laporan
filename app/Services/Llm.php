<?php

namespace App\Services;

use App\Enums\Category;
use App\Enums\Urgency;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * The only door to the AI model, and it does one task: classify citizen posts.
 * The system prompt and JSON schema are fixed here, so no caller can send the model any other instruction.
 */
class Llm
{
    /**
     * Set once the primary server fails, so the rest of this run goes straight to the fallback.
     */
    private bool $primaryDown = false;

    /**
     * Classify posts and return one result per item; callers match results on `id`.
     * Uses the fallback server (if configured) when the primary is unreachable, times out or errors.
     *
     * @param  list<array<string, mixed>>  $items  Masked classification input: id, jenis, teks, konteks, lokasi_tag.
     * @return list<array<string, mixed>>
     */
    public function classify(array $items): array
    {
        $user = "Klasifikasikan item berikut:\n".json_encode($items, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $fallback = config('services.llm.fallback');

        if ($this->primaryDown && filled($fallback['url'] ?? null)) {
            return $this->ask($fallback, $user);
        }

        try {
            return $this->ask(config('services.llm'), $user);
        } catch (ConnectionException|RequestException $e) {
            if (blank($fallback['url'] ?? null)) {
                throw $e;
            }

            Log::warning('Primary LLM failed, switching to fallback for this run.', ['url' => config('services.llm.url'), 'error' => $e->getMessage()]);
            $this->primaryDown = true;

            return $this->ask($fallback, $user);
        }
    }

    /**
     * Changes whenever the prompt or schema changes, so cached classifications from older rules are not reused.
     */
    public function version(): string
    {
        return hash('sha256', $this->systemPrompt().json_encode($this->schema()));
    }

    /**
     * @param  array{url: string, model: string, key?: ?string, reasoning_effort?: ?string}  $server
     * @return list<array<string, mixed>>
     */
    private function ask(array $server, string $user): array
    {
        $content = Http::baseUrl($server['url'])
            ->when($server['key'] ?? null, fn ($http, string $key) => $http->withToken($key))
            ->connectTimeout(5)
            // Ollama needs about 2.5 minutes to load the model on its first call.
            ->timeout(300)
            ->post('/chat/completions', [
                'model' => $server['model'],
                'temperature' => 0,
                'messages' => [
                    ['role' => 'system', 'content' => $this->systemPrompt()],
                    ['role' => 'user', 'content' => $user],
                ],
                'response_format' => [
                    'type' => 'json_schema',
                    'json_schema' => ['name' => 'result', 'strict' => true, 'schema' => $this->schema()],
                ],
                // Qwen3 thinks before answering by default and then leaves `content` empty under a JSON schema.
                // LM Studio and Ollama honor reasoning_effort=none; chat_template_kwargs had no effect.
                // Empty means not sent, for providers that reject "none" (Gemini 3+).
                ...filled($server['reasoning_effort'] ?? null) ? ['reasoning_effort' => $server['reasoning_effort']] : [],
            ])
            ->throw()
            ->json('choices.0.message.content');

        $decoded = json_decode((string) $content, true);

        if (! is_array($decoded)) {
            throw new RuntimeException('LLM did not return valid JSON: '.str($content)->limit(200));
        }

        return array_values(array_filter($decoded['items'] ?? [], 'is_array'));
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
                            'authenticity' => ['type' => 'number'],
                        ],
                        'required' => ['id', 'is_complaint', 'title', 'summary', 'category', 'urgency', 'kecamatan', 'desa', 'opd', 'confidence', 'authenticity'],
                    ],
                ],
            ],
            'required' => ['items'],
        ];
    }
}
