<?php

namespace Tests\Feature;

use App\Modules\Analytics\Business\ExternalForecast;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class ExternalForecastTest extends TestCase
{
    private const URL = 'https://forecast.example.test/predict';

    public function test_sends_only_aggregate_fields_and_rejects_wrong_model_or_dates(): void
    {
        config(['services.forecast.prediction_url' => self::URL, 'services.forecast.token' => 'synthetic-token']);
        $snapshot = [
            'schema_version' => 'forecast-v1', 'run_id' => 'example-run', 'idempotency_key' => 'example-run',
            'target_definition_version' => 'target-1', 'dataset_version' => 'dataset-1',
            'feature_version' => 'features-1', 'attribution_version' => 'routing-1',
            'as_of' => '2026-11-09T00:00:00+03:00', 'timezone' => 'Asia/Damascus',
            'history_start' => '2026-11-08', 'history_end' => '2026-11-08',
            'forecast_start' => '2026-11-09', 'horizon_days' => 7, 'approved_model_version' => 'approved-1',
            'patient_reference' => 'omit-me',
            'series' => [[
                'key' => 'series-1', 'component_type' => 'packed_red_cells', 'abo_group' => 'O', 'rh_factor' => '+',
                'history' => [['date' => '2026-11-08', 'requested_units' => 2, 'complete' => true, 'donor_name' => 'omit-me']],
            ]],
        ];
        $output = Arr::only($snapshot, ['schema_version', 'run_id', 'target_definition_version', 'dataset_version',
            'feature_version', 'attribution_version', 'forecast_start', 'horizon_days', 'timezone']);
        $output += ['model_version' => 'approved-1', 'unit' => 'requested_units', 'series' => [[
            'key' => 'series-1', 'result_status' => 'ok', 'points' => array_map(fn ($day) => [
                'date' => sprintf('2026-11-%02d', $day), 'expected_units' => 2.5, 'p10_units' => 1, 'p50_units' => 2, 'p90_units' => 4,
                'method' => 'synthetic-external',
            ], range(9, 15)),
        ]]];
        $output['series'][0]['points'][0]['date'] = '2026-11-09';
        $wrongDate = $output;
        $wrongDate['series'][0]['points'][1]['date'] = '2026-11-09';
        Http::preventStrayRequests();
        Http::fake([self::URL => Http::sequence()->push($output)
            ->push(array_replace($output, ['model_version' => 'substitute']))->push($wrongDate)]);

        $service = app(ExternalForecast::class);
        $this->assertCount(7, $service->predict($snapshot)['points']);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer synthetic-token')
            && ! str_contains($request->body(), 'omit-me'));
        for ($i = 0; $i < 2; $i++) {
            try {
                $service->predict($snapshot);
                $this->fail('Invalid prediction accepted.');
            } catch (RuntimeException $error) {
                $this->assertSame('The external forecast result did not match the requested forecast.', $error->getMessage());
            }
        }
    }
}
