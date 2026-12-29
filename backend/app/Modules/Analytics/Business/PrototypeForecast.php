<?php

namespace App\Modules\Analytics\Business;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PrototypeForecast
{
    public const MODEL = 'XGBoost original';

    public const CHECKSUM = 'a87081da6918b0648b8b6e4369ca5d60efa46cc09cf19392e0bf1416d741e649';

    public function predict(array $input): array
    {
        $url = config('services.forecast.prediction_url') ?: rtrim(config('services.forecast.url'), '/').'/predict';
        $token = config('services.forecast.token');
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $local = $scheme === 'http' && app()->environment(['local', 'testing'])
            && in_array(parse_url($url, PHP_URL_HOST), ['127.0.0.1', 'localhost', '[::1]'], true);
        if (! filter_var($url, FILTER_VALIDATE_URL) || (! $local && $scheme !== 'https') || ! $token) {
            throw new RuntimeException('Forecast service is unconfigured.');
        }

        $response = Http::acceptJson()->withToken($token)->withoutRedirecting()
            ->connectTimeout(1)->timeout(min(15, max(1, config('services.forecast.timeout'))))
            ->post($url, $input);
        if (! $response->successful() || strlen($response->body()) > 32768) {
            throw new RuntimeException('Forecast service returned an invalid response.');
        }

        $data = $response->json();
        foreach (array_intersect_key($input, array_flip(['prediction_date', 'blood_type', 'horizon_days'])) as $key => $expected) {
            if (($data[$key] ?? null) !== $expected) {
                throw new RuntimeException('Forecast response does not match the request.');
            }
        }
        $points = $data['points'] ?? null;
        if (($data['model_checksum'] ?? null) !== self::CHECKSUM || ($data['model_name'] ?? null) !== self::MODEL
            || ! is_array($points) || ! array_is_list($points) || count($points) !== $input['horizon_days']) {
            throw new RuntimeException('Forecast provenance or point count is invalid.');
        }
        $start = CarbonImmutable::parse($input['prediction_date']);

        return array_map(function ($point, $offset) use ($start) {
            $units = $point['predicted_units'] ?? null;
            if (($point['date'] ?? null) !== $start->addDays($offset)->toDateString()
                || (! is_float($units) && ! is_int($units)) || ! is_finite($units)
                || $units < 0 || $units > 99999999.9999) {
                throw new RuntimeException('Forecast point is invalid.');
            }

            return ['date' => $point['date'], 'predicted_units' => $units];
        }, $points, array_keys($points));
    }
}
