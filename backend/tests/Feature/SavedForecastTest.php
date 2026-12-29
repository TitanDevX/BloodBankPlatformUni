<?php

namespace Tests\Feature;

use App\Modules\Analytics\Business\PrototypeForecast;
use App\Modules\Analytics\Business\RunForecast;
use Carbon\CarbonImmutable;
use Database\Seeders\SyntheticDomainSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SavedForecastTest extends TestCase
{
    use DatabaseTransactions;

    private function signIn(string $role, int $bank): int
    {
        $this->postJson('/api/v1/logout');
        $email = 'forecast-'.bin2hex(random_bytes(5)).'@example.test';
        $password = 'Synthetic-forecast-only-441!';
        $staff = DB::table('staff_accounts')->insertGetId([
            'name' => 'Synthetic forecast tester', 'email' => $email,
            'password_hash' => Hash::make($password), 'active' => true, 'created_at' => now(),
        ]);
        $assignment = DB::table('staff_assignments')->insertGetId([
            'staff_account_id' => $staff, 'role_id' => DB::table('roles')->where('code', $role)->value('id'),
            'scope' => 'bank', 'blood_bank_id' => $bank, 'assigned_by_staff_id' => $staff, 'assigned_at' => now(),
        ]);
        $this->postJson('/api/v1/login', compact('email', 'password'))->assertOk();

        return $assignment;
    }

    public function test_reads_the_exact_saved_result_without_recomputing_and_enforces_bank_scope(): void
    {
        $this->assertSame('blood_bank_foundation_test', DB::connection()->getDatabaseName());
        $this->seed(SyntheticDomainSeeder::class);
        Http::fake();
        $before = DB::table('forecast_runs')->where('id', 1)->first();
        $points = DB::table('demand_forecasts')->where('forecast_run_id', 1)->get()->all();
        $this->getJson('/api/v1/forecasts')->assertUnauthorized();

        $assignment = $this->signIn('bank_administrator', 1);
        $this->getJson('/api/v1/forecasts')->assertOk()->assertJsonPath('data.0.id', 1);
        $this->getJson('/api/v1/forecasts/1')->assertOk()
            ->assertJsonPath('data.id', 1)
            ->assertJsonPath('data.points.0.predicted_units', '2.0000');
        $this->getJson('/api/v1/forecasts/999999')->assertNotFound();
        DB::table('staff_assignments')->where('id', $assignment)->update(['removed_at' => now(), 'removed_by_staff_id' => 3]);
        $this->getJson('/api/v1/forecasts/1')->assertForbidden();

        $this->signIn('bank_administrator', 2);
        $this->getJson('/api/v1/forecasts')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/forecasts/1')->assertNotFound();
        $this->signIn('inventory_staff', 1);
        $this->getJson('/api/v1/forecasts/1')->assertForbidden();

        $this->assertEquals($before, DB::table('forecast_runs')->where('id', 1)->first());
        $this->assertEquals($points, DB::table('demand_forecasts')->where('forecast_run_id', 1)->get()->all());
        Http::assertNothingSent();
    }

    public function test_queues_and_publishes_only_exact_bank_scoped_complete_history(): void
    {
        $this->assertSame('blood_bank_foundation_test', DB::connection()->getDatabaseName());
        $this->seed(SyntheticDomainSeeder::class);
        $today = CarbonImmutable::now('Asia/Damascus')->startOfDay();
        $url = 'http://127.0.0.1:8900/predict';
        config([
            'services.forecast.prototype_enabled' => true,
            'services.forecast.complete_bank' => 'SYN-blood_banks-A',
            'services.forecast.complete_from' => $today->subDays(7)->toDateString(),
            'services.forecast.complete_through' => $today->subDay()->toDateString(),
            'services.forecast.prediction_url' => $url, 'services.forecast.token' => 'test-only',
        ]);
        $selection = ['component_type' => 'packed_red_cells', 'abo_group' => 'A', 'rh_factor' => '+', 'horizon_days' => 7];
        $this->postJson('/api/v1/forecasts', $selection)->assertUnauthorized();
        $this->signIn('receptionist', 1);
        $this->postJson('/api/v1/forecasts', $selection)->assertForbidden();
        $this->signIn('bank_administrator', 1);
        $this->postJson('/api/v1/forecasts', [...$selection, 'horizon_days' => 30])
            ->assertUnprocessable()->assertJsonStructure(['error' => ['fields' => ['history']]]);

        $previousDayStart = $today->subDay()->utc()->toDateTimeString();
        $pending = (array) DB::table('requests')->where('id', 2)->first();
        $rejected = (array) DB::table('requests')->where('id', 4)->first();
        unset($pending['id'], $rejected['id']);
        $observed = [...$pending, 'component_type' => 'packed_red_cells', 'abo_group' => 'A',
            'submitted_at' => $previousDayStart, 'matched_at' => $previousDayStart, 'quantity_units' => 3];
        DB::table('requests')->insert([
            [...$observed, 'request_reference' => 'FORECAST-OBSERVED'],
            [...$rejected, 'request_reference' => 'FORECAST-REJECTED', 'component_type' => 'packed_red_cells',
                'abo_group' => 'A', 'submitted_at' => $previousDayStart, 'matched_at' => $previousDayStart,
                'rejected_at' => $today->subDay()->addHour()->utc()->toDateTimeString(), 'quantity_units' => 4],
            [...$observed, 'request_reference' => 'FORECAST-FOREIGN', 'addressed_bank_id' => 2],
            [...$observed, 'request_reference' => 'FORECAST-OTHER-COMPONENT', 'component_type' => 'platelets'],
            [...$observed, 'request_reference' => 'FORECAST-TODAY', 'submitted_at' => $today->utc()->toDateTimeString(),
                'matched_at' => $today->utc()->toDateTimeString()],
        ]);
        $expectedHistory = array_map(fn ($offset) => [
            'date' => $today->subDays($offset)->toDateString(),
            'units_requested' => $offset === 1 ? 7 : 0,
        ], range(7, 1));

        Bus::fake([RunForecast::class]);
        $id = $this->postJson('/api/v1/forecasts', $selection)->assertAccepted()->json('data.id');
        $this->postJson('/api/v1/forecasts', $selection)->assertAccepted()->assertJsonPath('data.id', $id);
        Bus::assertDispatchedTimes(RunForecast::class, 1);
        $this->assertDatabaseMissing('demand_forecasts', ['forecast_run_id' => $id]);
        $points = array_map(fn ($offset) => [
            'date' => $today->addDays($offset)->toDateString(), 'predicted_units' => 2.25,
        ], range(0, 6));
        Http::fake([$url => Http::response([
            'prediction_date' => $today->toDateString(), 'blood_type' => 'A+', 'horizon_days' => 7,
            'model_checksum' => PrototypeForecast::CHECKSUM, 'model_name' => PrototypeForecast::MODEL,
            'points' => $points,
        ])]);
        (new RunForecast($id))->handle(app(PrototypeForecast::class));

        Http::assertSentCount(1);
        $request = Http::recorded()->first()[0];
        $this->assertSame($url, $request->url());
        $this->assertSame('POST', $request->method());

        // MySQL JSON can reorder object keys. Preserve history order and strict value types.
        $payload = $request->data();
        ksort($payload);
        foreach ($payload['history'] as $index => $day) {
            ksort($day);
            $payload['history'][$index] = $day;
        }
        $this->assertSame([
            'blood_type' => 'A+',
            'history' => $expectedHistory,
            'horizon_days' => 7,
            'prediction_date' => $today->toDateString(),
        ], $payload);
        $this->getJson("/api/v1/forecasts/runs/{$id}")->assertOk()->assertJsonPath('data.status', 'succeeded');
        $this->getJson("/api/v1/forecasts/{$id}")->assertOk()->assertJsonCount(7, 'data.points')
            ->assertJsonCount(7, 'data.history')->assertJsonPath('data.points.0.predicted_units', '2.2500');
        $this->assertSame(7, DB::table('demand_forecasts')->where('forecast_run_id', $id)->count());
        $this->signIn('bank_administrator', 2);
        $this->getJson("/api/v1/forecasts/{$id}")->assertNotFound();
        $this->getJson("/api/v1/forecasts/runs/{$id}")->assertNotFound();

        $assignment = $this->signIn('bank_administrator', 1);
        $queued = $this->postJson('/api/v1/forecasts', $selection)->assertAccepted()->json('data.id');
        DB::table('staff_assignments')->where('id', $assignment)->update([
            'removed_at' => now(), 'removed_by_staff_id' => DB::table('staff_assignments')->where('id', $assignment)->value('staff_account_id'),
        ]);
        (new RunForecast($queued))->handle(app(PrototypeForecast::class));
        Http::assertSentCount(1);
        $this->assertDatabaseHas('forecast_runs', ['id' => $queued, 'status' => 'failed']);
        $this->assertDatabaseMissing('demand_forecasts', ['forecast_run_id' => $queued]);
    }
}
