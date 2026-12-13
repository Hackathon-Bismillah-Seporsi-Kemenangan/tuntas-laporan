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
     * Start crawling + classification in the background. A second click while it runs, or a click after the daily limit, only returns the status.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        // The lock stops two clicks at the same moment from both dispatching a paid run.
        Cache::lock('refresh-data:dispatch', 10)->get(function () {
            if (! RefreshData::isRunning() && RefreshData::runsToday() < config('jember.refresh_daily_limit')) {
                RefreshData::countRun();
                $runId = now()->toIso8601String();
                RefreshData::status(['state' => 'running', 'step' => 0, 'label' => 'Menunggu antrean', 'errors' => [], 'pid' => null, 'started_at' => $runId, 'finished_at' => null]);
                RefreshData::dispatch($runId);
            }
        });

        return $request->expectsJson() ? response()->json(RefreshData::current()) : back();
    }

    public function show(): JsonResponse
    {
        return response()->json(RefreshData::current());
    }

    public function destroy(Request $request): JsonResponse|RedirectResponse
    {
        RefreshData::stop();

        return $request->expectsJson() ? response()->json(RefreshData::current()) : back();
    }
}
