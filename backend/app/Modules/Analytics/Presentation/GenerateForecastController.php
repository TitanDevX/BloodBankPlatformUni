<?php

namespace App\Modules\Analytics\Presentation;

use App\Models\ForecastRun;
use App\Modules\Accounts\Business\AccessPolicy;
use App\Modules\Analytics\Business\ForecastCoverage;
use App\Modules\Analytics\Business\QueueForecast;
use App\Modules\Analytics\DataAccess\ForecastDemandHistory;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class GenerateForecastController
{
    public function store(Request $request, QueueForecast $queue, ForecastDemandHistory $demand)
    {
        $actor = app(AccessPolicy::class)->context($request, 'forecasts.generate');
        if (! app()->environment(['local', 'testing']) || (! ForecastCoverage::isDemo($actor->bloodBank) && ! config('services.forecast.prototype_enabled'))) {
            return ApiResponse::error('FORECAST_DISABLED', 'Forecast generation has not been enabled for this installation.', 503);
        }
        $queueDatabase = config('queue.connections.database.connection') ?: config('database.default');
        if ($queueDatabase !== config('database.default') || config('database.default') !== 'mysql') {
            return ApiResponse::error('FORECAST_QUEUE_UNAVAILABLE', 'Forecast generation requires the application MySQL queue.', 503);
        }
        $data = $request->validate(ForecastSelection::RULES);
        $run = $queue->create($actor, array_diff_key($data, ['horizon_days' => true]), (int) $data['horizon_days'], $demand);

        return response()->json(['data' => $run->only(['id', 'status'])], $run->status === 'succeeded' ? 200 : 202);
    }

    public function status(Request $request, int $id)
    {
        $actor = app(AccessPolicy::class)->context($request, 'forecasts.generate');
        $run = ForecastRun::where('blood_bank_id', $actor->blood_bank_id)
            ->where('requested_by_staff_id', $actor->staff_account_id)->findOrFail($id);

        return response()->json(['data' => $run->only(['id', 'status', 'error_code'])]);
    }
}
