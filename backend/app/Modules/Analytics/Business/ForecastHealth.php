<?php

namespace App\Modules\Analytics\Business;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class ForecastHealth
{
    public function check(): array
    {
        $token = config('services.forecast.token');
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Forecast service authentication is not configured.');
        }

        $response = Http::acceptJson()->withToken($token)->withoutRedirecting()
            ->connectTimeout(1)->timeout(config('services.forecast.timeout'))
            ->get(rtrim(config('services.forecast.url'), '/').'/health');
        $data = $response->json('data');
        if (! $response->successful() || ! is_array($data) || count($data) !== 3
            || ! in_array($data['service'] ?? null, ['forecast-model', 'forecast-stub'], true)
            || ($data['status'] ?? null) !== 'ok'
            || ($data['schema_version'] ?? null) !== 'foundation-v1') {
            throw new RuntimeException('Invalid forecast health response.');
        }

        return $data;
    }
}
