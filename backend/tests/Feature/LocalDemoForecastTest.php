<?php

namespace Tests\Feature;

use App\Models\BloodBank;
use App\Models\Hospital;
use App\Models\Role;
use App\Models\StaffAccount;
use App\Modules\Accounts\Business\LocalAccounts;
use App\Modules\Analytics\Business\ForecastCoverage;
use App\Modules\Analytics\Business\PrototypeForecast;
use App\Modules\Analytics\Business\RunForecast;
use App\Modules\Analytics\DataAccess\ForecastDemandHistory;
use App\Modules\Inventory\Business\StockEligibility;
use Carbon\CarbonImmutable;
use Database\Seeders\LocalDemoAccountsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LocalDemoForecastTest extends TestCase
{
    use DatabaseTransactions;

    public function test_demo_seed_provides_complete_daily_demand_and_linked_inventory(): void
    {
        $this->assertSame('blood_bank_foundation_test', DB::connection()->getDatabaseName());
        $this->app->instance('env', 'local');
        $url = 'http://127.0.0.1:8900/predict';
        config(['local_accounts.enabled' => true, 'services.forecast.prototype_enabled' => false,
            'services.forecast.prediction_url' => $url, 'services.forecast.token' => 'test-only']);
        $this->travelTo(CarbonImmutable::parse('2026-12-06 09:00:00', 'Asia/Damascus'));
        $this->artisan('demo:seed-data')->assertSuccessful();
        $this->artisan('demo:seed-data')->assertSuccessful();

        $bank = BloodBank::where('public_id', LocalAccounts::BANK)->firstOrFail();
        $this->assertSame(720, DB::table('requests')->where('addressed_bank_id', $bank->id)->count());
        $this->assertSame(8, DB::table('donations')->where('blood_bank_id', $bank->id)->where('status', 'Released')->count());
        $this->assertSame(8, DB::table('donation_samples')->where('blood_bank_id', $bank->id)->count());
        $this->assertSame(24, app(StockEligibility::class)->eligibleQuery()
            ->whereHas('donation', fn ($query) => $query->where('blood_bank_id', $bank->id))->count());

        $today = CarbonImmutable::now('Asia/Damascus')->startOfDay();
        $series = ['component_type' => 'platelets', 'abo_group' => 'AB', 'rh_factor' => '-'];
        $fixture = (array) DB::table('requests')
            ->where('request_reference', ForecastDemandHistory::demoReference($series, $today->subDay()))->first();
        unset($fixture['id']);
        DB::table('requests')->insert(array_replace($fixture, [
            'request_reference' => 'MANUAL-DEMO-REQUEST', 'quantity_units' => 100,
            'matching_policy_version' => 'p7-match-1',
        ]));
        $otherBank = BloodBank::create([
            'public_id' => 'FORECAST-OTHER-BANK', 'display_name' => 'Other bank',
            'active' => true, 'address' => 'Test location',
        ]);
        DB::table('requests')->insert(array_replace($fixture, [
            'request_reference' => 'FOREIGN-BANK-HISTORY', 'addressed_bank_id' => $otherBank->id,
            'quantity_units' => 80,
        ]));
        $historyPath = '/api/v1/forecasts/history?'.http_build_query($series + ['horizon_days' => 7]);
        $this->getJson($historyPath)->assertUnauthorized();
        $hospitalStaff = StaffAccount::where('email', LocalDemoAccountsSeeder::EMAILS['hospital_staff'])->firstOrFail();
        $this->actingAs($hospitalStaff)->getJson($historyPath)->assertForbidden();
        $this->withSession(['_token' => 'demo-token'])->withHeader('X-CSRF-TOKEN', 'demo-token')
            ->postJson('/api/v1/login', [
                'email' => LocalDemoAccountsSeeder::EMAILS['bank_administrator'],
                'password' => LocalDemoAccountsSeeder::PASSWORD,
            ])->assertOk();
        Http::preventStrayRequests();
        Http::record();
        Bus::fake([RunForecast::class]);
        $this->getJson($historyPath.'&bank_id='.$otherBank->id)->assertOk()
            ->assertJsonCount(7, 'data')
            ->assertJsonPath('data.6.date', $today->subDay()->toDateString())
            ->assertJsonPath('data.6.units_requested', (int) $fixture['quantity_units'] + 100);
        $this->getJson('/api/v1/forecasts/history?'.http_build_query($series + ['horizon_days' => 30]))
            ->assertOk()->assertJsonCount(30, 'data')
            ->assertJsonPath('data.0.date', $today->subDays(30)->toDateString());
        $this->getJson('/api/v1/forecasts/history?'.http_build_query($series + ['horizon_days' => 8]))
            ->assertUnprocessable();
        Http::assertNothingSent();
        Bus::assertNotDispatched(RunForecast::class);
        $this->assertDatabaseMissing('forecast_runs', ['blood_bank_id' => $bank->id]);

        foreach ([7, 30] as $days) {
            $id = $this->withSession(['_token' => 'demo-token'])->withHeader('X-CSRF-TOKEN', 'demo-token')
                ->postJson('/api/v1/forecasts', $series + ['horizon_days' => $days])->assertAccepted()->json('data.id');
            $run = DB::table('forecast_runs')->find($id);
            $this->assertSame(ForecastCoverage::DEMO, $run->dataset_version);
            $input = json_decode($run->parameters, true, flags: JSON_THROW_ON_ERROR)['input'];
            $this->assertCount($days, $input['history']);
            $this->assertSame($today->subDays($days)->toDateString(), $input['history'][0]['date']);
            $this->assertSame($today->subDay()->toDateString(), $input['history'][$days - 1]['date']);
            $this->assertGreaterThan(0, min(array_column($input['history'], 'units_requested')));
            $this->assertSame((int) $fixture['quantity_units'], $input['history'][$days - 1]['units_requested']);
        }

        $points = array_map(fn ($offset) => [
            'date' => $today->addDays($offset)->toDateString(), 'predicted_units' => 2.25,
        ], range(0, 29));
        Http::fake([$url => Http::response([
            'prediction_date' => $today->toDateString(), 'blood_type' => 'AB-', 'horizon_days' => 30,
            'model_checksum' => PrototypeForecast::CHECKSUM, 'model_name' => PrototypeForecast::MODEL,
            'points' => $points,
        ])]);
        (new RunForecast($id))->handle(app(PrototypeForecast::class));
        $this->getJson('/api/v1/forecasts/'.$id)->assertOk()
            ->assertJsonCount(30, 'data.history')->assertJsonCount(30, 'data.points');

        DB::table('requests')->where('request_reference', ForecastDemandHistory::demoReference($series, $today->subDay()))->delete();
        $this->withSession(['_token' => 'demo-token'])->withHeader('X-CSRF-TOKEN', 'demo-token')
            ->postJson('/api/v1/forecasts', $series + ['horizon_days' => 7])->assertUnprocessable()
            ->assertJsonStructure(['error' => ['fields' => ['history']]]);
        Bus::assertDispatchedTimes(RunForecast::class, 2);
    }

    public function test_seeded_stock_can_only_match_the_demo_hospital(): void
    {
        $this->app->instance('env', 'local');
        config(['local_accounts.enabled' => true]);
        $this->artisan('demo:seed-data')->assertSuccessful();
        $criteria = ['component_type' => 'platelets', 'abo_group' => 'AB', 'rh_factor' => '-', 'quantity_units' => 1];

        $demo = StaffAccount::where('email', LocalDemoAccountsSeeder::EMAILS['hospital_staff'])->firstOrFail();
        $this->actingAs($demo)->withSession(['_token' => 'demo-token'])->withHeader('X-CSRF-TOKEN', 'demo-token')
            ->postJson('/api/v1/request-matches', $criteria)->assertOk()
            ->assertJsonPath('data.match.blood_bank.public_id', LocalAccounts::BANK);

        $hospital = Hospital::create([
            'public_id' => 'FORECAST-OTHER-HOSPITAL', 'display_name' => 'Non-demo test hospital',
            'active' => true, 'address' => 'Test location', 'latitude' => 33.5, 'longitude' => 36.3,
        ]);
        $staff = StaffAccount::create([
            'name' => 'Test hospital staff', 'email' => 'forecast-ordinary-hospital@example.test',
            'password_hash' => Hash::make('Test-hospital-only!'), 'active' => true, 'created_at' => now(),
        ]);
        $staff->assignments()->create([
            'role_id' => Role::where('code', 'hospital_staff')->value('id'), 'scope' => 'hospital',
            'hospital_id' => $hospital->id, 'assigned_by_staff_id' => $staff->id, 'assigned_at' => now(),
        ]);
        $this->actingAs($staff)->withSession(['_token' => 'demo-token'])->withHeader('X-CSRF-TOKEN', 'demo-token')
            ->postJson('/api/v1/request-matches', $criteria)->assertOk()
            ->assertJsonMissing(['public_id' => LocalAccounts::BANK]);
    }
}
