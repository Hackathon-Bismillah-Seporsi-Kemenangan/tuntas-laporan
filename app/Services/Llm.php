<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class Llm
{
    /**
     * Ask the chat model for JSON that matches $schema and return it decoded.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public function json(string $system, string $user, array $schema): array
    {
        $content = Http::baseUrl(config('services.llm.url'))
            ->when(config('services.llm.key'), fn ($http, string $key) => $http->withToken($key))
            ->connectTimeout(5)
            ->timeout(300)
            ->post('/chat/completions', [
                'model' => config('services.llm.model'),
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
                // LM Studio honors reasoning_effort=none; chat_template_kwargs had no effect.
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
