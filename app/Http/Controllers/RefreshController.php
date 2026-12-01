<?php

namespace App\Http\Controllers;

use App\Jobs\RefreshData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class RefreshController extends Controller
{
    /**
     * Start crawling + classification in the background. A second click while it runs only returns the status.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        // The lock stops two clicks at the same moment from both dispatching a paid run.
        Cache::lock('refresh-data:dispatch', 10)->get(function () {
            if (! RefreshData::isRunning()) {
                RefreshData::status(['state' => 'running', 'step' => 0, 'label' => 'Menunggu antrean', 'errors' => [], 'started_at' => now()->toIso8601String(), 'finished_at' => null]);
                RefreshData::dispatch();
            }
        });

        return $request->expectsJson() ? response()->json(RefreshData::status()) : back();
    }

    public function show(): JsonResponse
    {
        return response()->json(RefreshData::status());
    }
}
