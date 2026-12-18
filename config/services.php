<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'apify' => [
        'token' => env('APIFY_TOKEN'),
    ],

    // Any OpenAI-compatible chat API. Default: LM Studio on this machine.
    'llm' => [
        'url' => env('LLM_BASE_URL', 'http://127.0.0.1:1234/v1'),
        'model' => env('LLM_MODEL', 'qwen/qwen3.5-9b'),
        'key' => env('LLM_API_KEY'),
        // Qwen on Ollama/LM Studio needs "none" to answer under a JSON schema. Leave it empty for Gemini 3+, which cannot turn thinking off.
        'reasoning_effort' => env('LLM_REASONING_EFFORT', 'none'),
        // Used when the primary is unreachable or errors, e.g. Ollama on another laptop down -> LM Studio on this Mac. Leave LLM_FALLBACK_BASE_URL empty to disable.
        'fallback' => [
            'url' => env('LLM_FALLBACK_BASE_URL'),
            'model' => env('LLM_FALLBACK_MODEL', 'qwen/qwen3.5-9b'),
            'key' => env('LLM_FALLBACK_API_KEY'),
            'reasoning_effort' => env('LLM_FALLBACK_REASONING_EFFORT', 'none'),
        ],
    ],

    // Speech to text for the complaint form: our own Speaches (Whisper) server, OpenAI-compatible.
    'stt' => [
        'url' => env('STT_BASE_URL', 'http://127.0.0.1:8001/v1'),
        'model' => env('STT_MODEL', 'Systran/faster-whisper-small'),
        'key' => env('STT_API_KEY'),
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
