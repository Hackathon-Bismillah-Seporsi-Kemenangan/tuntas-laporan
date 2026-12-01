<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class Llm
{
    /**
     * Set once the primary server fails, so the rest of this run goes straight to the fallback.
     */
    private bool $primaryDown = false;

    /**
     * Ask the chat model for JSON that matches $schema and return it decoded.
     * Uses the fallback server (if configured) when the primary is unreachable, times out or errors.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public function json(string $system, string $user, array $schema): array
    {
        $fallback = config('services.llm.fallback');

        if ($this->primaryDown && filled($fallback['url'] ?? null)) {
            return $this->ask($fallback, $system, $user, $schema);
        }

        try {
            return $this->ask(config('services.llm'), $system, $user, $schema);
        } catch (ConnectionException|RequestException $e) {
            if (blank($fallback['url'] ?? null)) {
                throw $e;
            }

            Log::warning('Primary LLM failed, switching to fallback for this run.', ['url' => config('services.llm.url'), 'error' => $e->getMessage()]);
            $this->primaryDown = true;

            return $this->ask($fallback, $system, $user, $schema);
        }
    }

    /**
     * @param  array{url: string, model: string, key?: ?string}  $server
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function ask(array $server, string $system, string $user, array $schema): array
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
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => $user],
                ],
                'response_format' => [
                    'type' => 'json_schema',
                    'json_schema' => ['name' => 'result', 'strict' => true, 'schema' => $schema],
                ],
                // Qwen3 thinks before answering by default and then leaves `content` empty under a JSON schema.
                // LM Studio and Ollama honor reasoning_effort=none; chat_template_kwargs had no effect.
                'reasoning_effort' => 'none',
            ])
            ->throw()
            ->json('choices.0.message.content');

        $decoded = json_decode((string) $content, true);

        if (! is_array($decoded)) {
            throw new RuntimeException('LLM did not return valid JSON: '.str($content)->limit(200));
        }

        return $decoded;
    }
}
