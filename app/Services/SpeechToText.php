<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

/**
 * Turns a citizen's voice recording into text with our own Whisper server (Speaches, OpenAI-compatible),
 * so the voice never leaves our infrastructure and every browser that can record audio is supported.
 */
class SpeechToText
{
    public function transcribe(UploadedFile $audio): string
    {
        $server = config('services.stt');
        // The decoder goes by the file name, so keep the browser's container format (webm, ogg, m4a).
        $extension = preg_replace('/[^a-z0-9]/', '', strtolower($audio->getClientOriginalExtension())) ?: 'webm';

        return trim((string) Http::baseUrl($server['url'])
            ->when($server['key'] ?? null, fn ($http, string $key) => $http->withToken($key))
            ->connectTimeout(5)
            // Whisper small on CPU needs some seconds per minute of audio, more on the first call while the model loads.
            ->timeout(120)
            ->attach('file', fopen($audio->getRealPath(), 'r'), 'suara.'.$extension)
            ->post('/audio/transcriptions', ['model' => $server['model'], 'language' => 'id', 'response_format' => 'json'])
            ->throw()
            ->json('text'));
    }
}
