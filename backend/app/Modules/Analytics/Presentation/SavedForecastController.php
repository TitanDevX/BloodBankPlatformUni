<?php

namespace App\Modules\Analytics\Presentation;

use App\Modules\Accounts\Business\AccessPolicy;
use App\Modules\Analytics\DataAccess\ForecastDemandHistory;
use App\Modules\Analytics\DataAccess\SavedForecastQueries;
use App\Support\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class SavedForecastController
{
    public function index(Request $request, SavedForecastQueries $forecasts)
    {
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $actor = app(AccessPolicy::class)->context($request, 'forecasts.view');
        $page = $forecasts->list($actor->blood_bank_id, $data['page'] ?? 1);

        return ApiResponse::page($page);
    }

    public function history(Request $request, ForecastDemandHistory $demand)
    {
        $actor = app(AccessPolicy::class)->context($request, 'forecasts.view');
        $selection = $request->validate(ForecastSelection::RULES);
        $days = (int) $selection['horizon_days'];
        $today = CarbonImmutable::now('Asia/Damascus')->startOfDay();
        $series = array_diff_key($selection, ['horizon_days' => true]);

        return response()->json(['data' => $demand->read(
            $actor->blood_bank_id, $series, $today->subDays($days), $today,
        )]);
    }

    public function show(Request $request, int $id, SavedForecastQueries $forecasts)
    {
        $actor = app(AccessPolicy::class)->context($request, 'forecasts.view');
        $run = $forecasts->find($actor->blood_bank_id, $id);
        $points = $forecasts->points($run);

        return response()->json(['data' => [
            ...$run->only(['id', 'status', 'forecast_start', 'horizon_days', 'completed_at', 'model_version', 'quality_flags']),
            'blood_bank' => $run->bloodBank->only(['public_id', 'display_name']),
            'history' => $run->parameters['input']['history'] ?? [],
            'points' => $points,
        ]]);
    }
}
