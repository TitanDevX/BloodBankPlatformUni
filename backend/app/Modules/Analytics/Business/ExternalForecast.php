<?php

namespace App\Modules\Analytics\Business;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Transport for a prepared, validated aggregate snapshot of one forecast series. */
class ExternalForecast
{
    public function predict(array $snapshot): array
    {
        $url = config('services.forecast.prediction_url');
        $token = config('services.forecast.token');
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)
            || parse_url($url, PHP_URL_SCHEME) !== 'https' || ! is_string($token) || $token === '') {
            throw new RuntimeException('The external forecast service is not configured.');
        }

        $payload = Arr::only($snapshot, [
            'schema_version', 'run_id', 'idempotency_key', 'target_definition_version',
            'dataset_version', 'feature_version', 'attribution_version', 'as_of',
            'timezone', 'history_start', 'history_end', 'forecast_start', 'horizon_days',
            'approved_model_version',
        ]);
        $series = $snapshot['series'][0] ?? null;
        if (count($payload) !== 14 || ($payload['horizon_days'] ?? null) !== 7
            || ! is_array($series) || count($snapshot['series']) !== 1
            || ! is_array($series['history'] ?? null)) {
            throw new RuntimeException('The forecast snapshot is incomplete.');
        }
        $payload['series'] = [Arr::only($series, ['key', 'component_type', 'abo_group', 'rh_factor']) + [
            'history' => array_map(fn (array $day) => Arr::only($day, ['date', 'requested_units', 'complete']), $series['history']),
        ]];

        try {
            $response = Http::acceptJson()->withToken($token)->withoutRedirecting()
                ->connectTimeout(1)->timeout(config('services.forecast.timeout'))
                ->post($url, $payload);
        } catch (ConnectionException) {
            throw new RuntimeException('The external forecast service could not be reached.');
        }

        if (! $response->successful()) {
            throw new RuntimeException('The external forecast service did not return a result.');
        }

        return $this->validate($payload, $response->json());
    }

    private function validate(array $input, mixed $output): array
    {
        $invalid = new RuntimeException('The external forecast result did not match the requested forecast.');
        if (! is_array($output) || ($output['model_version'] ?? null) !== $input['approved_model_version']
            || ($output['unit'] ?? null) !== 'requested_units') {
            throw $invalid;
        }

        foreach (['schema_version', 'run_id', 'dataset_version', 'target_definition_version',
            'feature_version', 'attribution_version', 'forecast_start', 'horizon_days', 'timezone'] as $field) {
            if (($output[$field] ?? null) !== $input[$field]) {
                throw $invalid;
            }
        }

        $series = $output['series'] ?? null;
        $result = $series[0] ?? null;
        if (! is_array($series) || count($series) !== 1 || ! is_array($result)
            || ($result['key'] ?? null) !== $input['series'][0]['key']) {
            throw $invalid;
        }
        $status = $result['result_status'] ?? null;
        $points = $result['points'] ?? null;
        if ($status === 'unavailable' && ($points === [] || $points === null)
            && is_string($result['reason_code'] ?? null) && trim($result['reason_code']) !== '') {
            return ['result_status' => $status, 'reason_code' => $result['reason_code'], 'points' => []];
        }
        if (! in_array($status, ['ok', 'fallback'], true) || ! is_array($points)
            || ! array_is_list($points) || count($points) !== $input['horizon_days']) {
            throw $invalid;
        }

        $start = CarbonImmutable::parse($input['forecast_start'], $input['timezone']);
        foreach ($points as $offset => $point) {
            if (! is_array($point) || ($point['date'] ?? null) !== $start->addDays($offset)->toDateString()
                || ! is_string($point['method'] ?? null) || trim($point['method']) === '') {
                throw $invalid;
            }
            foreach (['expected_units', 'p10_units', 'p50_units', 'p90_units'] as $field) {
                $value = $point[$field] ?? null;
                if ((! is_int($value) && ! is_float($value)) || ! is_finite($value) || $value < 0) {
                    throw $invalid;
                }
            }
            if ($point['p10_units'] > $point['p50_units'] || $point['p50_units'] > $point['p90_units']) {
                throw $invalid;
            }
        }

        return ['result_status' => $status, 'points' => $points];
    }
}
