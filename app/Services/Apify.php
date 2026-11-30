<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

class Apify
{
    /**
     * Run an Apify actor and return its dataset items.
     *
     * @param  array<string, mixed>  $input
     * @return list<array<string, mixed>>
     */
    public function run(string $actor, array $input): array
    {
        // Sync runs are capped at 300s by Apify; a retry starts a new paid run.
        return Http::baseUrl('https://api.apify.com/v2')
            ->withToken(config('services.apify.token'))
            ->connectTimeout(10)
            ->timeout(300)
            ->retry([2000, 5000], 0, fn (Throwable $e) => $e instanceof ConnectionException
                || ($e instanceof RequestException && ($e->response->serverError() || $e->response->status() === 429)))
            ->post('/acts/'.str_replace('/', '~', $actor).'/run-sync-get-dataset-items', $input)
            ->throw()
            ->json();
    }
}
