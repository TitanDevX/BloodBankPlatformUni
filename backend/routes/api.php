<?php

use App\Http\Controllers\HealthController;
use App\Modules\Analytics\Presentation\ForecastHealthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', HealthController::class);
    Route::get('/forecast/health', ForecastHealthController::class);

});
