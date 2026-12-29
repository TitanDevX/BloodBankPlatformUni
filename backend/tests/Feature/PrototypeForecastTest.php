<?php

namespace Tests\Feature;

use App\Modules\Analytics\Business\PrototypeForecast;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class PrototypeForecastTest extends TestCase
{
    public function test_both_horizons_pin_provenance_and_reject_misaligned_series(): void
    {
        $url = 'http://127.0.0.1:8900/predict';
        config(['services.forecast.prediction_url' => $url, 'services.forecast.token' => 'test-only']);
        Http::preventStrayRequests();
        $sequence = Http::sequence();
        Http::fake([$url => $sequence]);
        foreach ([7, 30] as $days) {
            $input = ['prediction_date' => '2026-12-05', 'blood_type' => 'A+', 'horizon_days' => $days, 'history' => []];
            $points = array_map(fn ($offset) => [
                'date' => CarbonImmutable::parse($input['prediction_date'])->addDays($offset)->toDateString(),
                'predicted_units' => 1.25,
            ], range(0, $days - 1));
            $data = [
                ...$input, 'model_checksum' => PrototypeForecast::CHECKSUM, 'model_name' => PrototypeForecast::MODEL,
                'points' => $points,
            ];
            $invalid = $data;
            $invalid['points'][1]['date'] = $invalid['points'][0]['date'];
            $sequence->push($data)->push($invalid);
            $service = app(PrototypeForecast::class);
            $this->assertSame($points, $service->predict($input));
            Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-only')
                && $request->data() === $input);
            try {
                $service->predict($input);
                $this->fail('A duplicate date was accepted.');
            } catch (RuntimeException $error) {
                $this->assertSame('Forecast point is invalid.', $error->getMessage());
            }
        }
    }
}
