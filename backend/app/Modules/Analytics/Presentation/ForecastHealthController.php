<?php

namespace App\Modules\Analytics\Presentation;

use App\Modules\Analytics\Business\ForecastHealth;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Throwable;

class ForecastHealthController
{
    public function __invoke(ForecastHealth $health): JsonResponse
    {
        try {
            return response()->json(['data' => $health->check()]);
        } catch (Throwable) {
            return ApiResponse::error('FORECAST_UNAVAILABLE', 'Forecast service unavailable.', 503);
        }
    }
}
