<?php

use App\Services\Llm;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.llm.url' => 'http://ollama.test/v1',
        'services.llm.model' => 'qwen3.5:9b-q4_K_M',
        'services.llm.fallback' => ['url' => 'http://lmstudio.test/v1', 'model' => 'qwen/qwen3.5-9b', 'key' => null],
    ]);
    Http::preventStrayRequests();
});

function answer(array $json): array
{
    return ['choices' => [['message' => ['content' => json_encode($json)]]]];
}

it('uses the primary server when it works', function () {
    Http::fake(['ollama.test/*' => Http::response(answer(['from' => 'ollama']))]);

    expect(app(Llm::class)->json('s', 'u', []))->toBe(['from' => 'ollama']);
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'lmstudio.test'));
});

it('switches to the fallback when the primary is unreachable, and stays there for the run', function () {
    Http::fake([
        'ollama.test/*' => Http::failedConnection(),
        'lmstudio.test/*' => Http::response(answer(['from' => 'lmstudio'])),
    ]);
    $llm = app(Llm::class);

    expect($llm->json('s', 'u', []))->toBe(['from' => 'lmstudio'])
        ->and($llm->json('s', 'u', []))->toBe(['from' => 'lmstudio']);

    // Primary tried once only; the fallback gets its own model name.
    Http::assertSentCount(3);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'lmstudio.test') && $request['model'] === 'qwen/qwen3.5-9b');
});

it('switches to the fallback when the primary returns a server error', function () {
    Http::fake([
        'ollama.test/*' => Http::response('model crashed', 500),
        'lmstudio.test/*' => Http::response(answer(['from' => 'lmstudio'])),
    ]);

    expect(app(Llm::class)->json('s', 'u', []))->toBe(['from' => 'lmstudio']);
});

it('fails as before when no fallback is configured', function () {
    config(['services.llm.fallback.url' => null]);
    Http::fake(['ollama.test/*' => Http::failedConnection()]);

    app(Llm::class)->json('s', 'u', []);
})->throws(ConnectionException::class);
