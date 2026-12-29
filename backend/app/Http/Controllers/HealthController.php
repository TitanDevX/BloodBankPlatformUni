<?php

namespace App\Http\Controllers;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('SELECT 1 AS connected');
        } catch (Throwable) {
            // Connection exceptions can contain credentials; never return or log them.
            return ApiResponse::error('DATABASE_UNAVAILABLE', 'Database connection unavailable.', 503);
        }

        return response()->json(['data' => [
            'service' => 'blood-bank-api', 'status' => 'ok', 'database' => 'ok',
        ]]);
    }
}
