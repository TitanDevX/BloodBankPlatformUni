<?php

namespace Tests\Feature;

use App\Models\BloodComponent;
use App\Modules\Inventory\Business\StockEligibility;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\SyntheticDomainSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReleaseWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'Release-test-only-!638';

    private int $bank;

    private int $otherBank;

    private array $receptionist;

    private array $collector;

    private array $processor;

    private array $labTech;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('blood_bank_foundation_test', DB::connection()->getDatabaseName());
        $this->seed(SyntheticDomainSeeder::class);
        $this->bank = $this->createBank('Release A');
        $this->otherBank = $this->createBank('Release B');
        $this->receptionist = $this->createAccount('receptionist', $this->bank);
        $this->collector = $this->createAccount('collection_staff', $this->bank);
        $this->processor = $this->createAccount('processing_technician', $this->bank);
        $this->labTech = $this->createAccount('laboratory_technician', $this->bank);
    }

    private function createBank(string $name): int
    {
        return DB::table('blood_banks')->insertGetId(['public_id' => 'REL-'.bin2hex(random_bytes(6)),
            'display_name' => $name, 'address' => 'Synthetic', 'active' => true]);
    }

    private function createAccount(string $role, int $bank): array
    {
        $id = DB::table('staff_accounts')->insertGetId(['name' => 'Release '.$role,
            'email' => 'release.'.bin2hex(random_bytes(6)).'@example.test', 'password_hash' => Hash::make(self::PASSWORD),
            'active' => true, 'created_at' => now()]);
        $assignment = DB::table('staff_assignments')->insertGetId(['staff_account_id' => $id,
            'role_id' => DB::table('roles')->where('code', $role)->value('id'), 'scope' => 'bank', 'blood_bank_id' => $bank,
            'hospital_id' => null, 'assigned_by_staff_id' => $id, 'assigned_at' => now()]);

        return ['id' => $id, 'assignment' => $assignment, 'email' => DB::table('staff_accounts')->where('id', $id)->value('email')];
    }

    private function signIn(array $account): void
    {
        $this->postJson('/api/v1/logout');
        $this->postJson('/api/v1/login', ['email' => $account['email'], 'password' => self::PASSWORD])->assertOk();
    }

    private function createAttempt(float $weight = 70, int $bank = 0): array
    {
        $donor = DB::table('donor_profiles')->insertGetId(['donor_reference' => 'REL-D-'.bin2hex(random_bytes(5)),
            'full_name' => 'Synthetic release donor', 'date_of_birth' => '1990-02-03', 'national_id' => null,
            'phone' => '+963 111 222 333', 'address' => null, 'created_at' => now()]);
        $id = DB::table('donations')->insertGetId(['donation_reference' => 'REL-A-'.bin2hex(random_bytes(5)),
            'donor_profile_id' => $donor, 'blood_bank_id' => $bank ?: $this->bank,
            'registered_by_staff_id' => $this->receptionist['id'], 'status' => 'Eligible', 'registered_at' => now()]);
        DB::table('assessment_results')->insert(['donation_id' => $id, 'answers' => json_encode(['identity_confirmed' => true]),
            'weight_kg' => $weight, 'hemoglobin_g_dl' => 14, 'systolic_bp_mmhg' => 120, 'diastolic_bp_mmhg' => 80,
            'pulse_bpm' => 72, 'temperature_c' => 36.8, 'final_decision' => 'Eligible',
            'assessed_by_staff_id' => $this->receptionist['id'], 'assessed_at' => now()]);

        return ['id' => $id, 'donor_reference' => DB::table('donor_profiles')->where('id', $donor)->value('donor_reference')];
    }

    private function collect(array $attempt): array
    {
        $this->signIn($this->collector);
        $started = $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/start', [
            'donor_reference' => $attempt['donor_reference'], 'bag_reference' => 'REL-BAG-'.bin2hex(random_bytes(5)),
            'samples' => ['REL-SAMPLE-'.bin2hex(random_bytes(5)), 'REL-SAMPLE-'.bin2hex(random_bytes(5))], 'labels_confirmed' => true,
        ])->assertOk()->json('data.attempt');
        $weight = (float) DB::table('assessment_results')->where('donation_id', $attempt['id'])->value('weight_kg');
        $volume = $weight >= 50 ? 450 : 350;
        $finished = $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/finish', [
            'outcome' => 'successful', 'volume_ml' => $volume,
        ])->assertOk()->json('data.attempt');

        return $finished;
    }

    private function recordLaboratory(array $attempt, array $results = []): array
    {
        $this->signIn($this->labTech);
        $samples = DB::table('donation_samples')->where('donation_id', $attempt['id'])->orderBy('id')->pluck('sample_reference')->all();
        $body = ['sample_references' => $samples, 'results' => array_merge(['hiv' => 'negative', 'hbv' => 'negative', 'hcv' => 'negative', 'syphilis' => 'negative'], $results),
            'abo_group' => 'O', 'rh_factor' => '+'];

        return $this->postJson('/api/v1/attempts/'.$attempt['id'].'/laboratory/results', $body)
            ->assertCreated()->json('data.attempt');
    }

    private function process(array $attempt, array $components = []): array
    {
        $this->signIn($this->processor);
        $unit = DB::table('blood_units')->where('donation_id', $attempt['id'])->first();
        $components = $components ?: [[
            'component_reference' => 'REL-COMP-'.bin2hex(random_bytes(5)), 'component_type' => 'packed_red_cells',
            'volume_ml' => 300, 'expiry_profile' => 'red_cells_sagm_42d', 'processing_decision' => 'accepted',
        ]];

        return $this->postJson('/api/v1/attempts/'.$attempt['id'].'/processing', [
            'bag_reference' => $unit->bag_reference, 'outcome' => 'successful', 'components' => $components,
        ])->assertOk()->json('data.attempt');
    }

    private function finalize(array $attempt, string $failureReason = ''): array
    {
        $this->signIn($this->labTech);

        return $this->postJson('/api/v1/attempts/'.$attempt['id'].'/laboratory/finalize', [
            'failure_reason' => $failureReason,
        ])->assertOk()->json('data.attempt');
    }

    public function test_processing_before_laboratory_releases_only_accepted_components_after_clearance(): void
    {
        $attempt = $this->createAttempt();
        $collected = $this->collect($attempt);
        $components = [
            ['component_reference' => 'REL-RBC-'.bin2hex(random_bytes(4)), 'component_type' => 'packed_red_cells', 'volume_ml' => 300, 'expiry_profile' => 'red_cells_sagm_42d', 'processing_decision' => 'accepted'],
            ['component_reference' => 'REL-PLT-'.bin2hex(random_bytes(4)), 'component_type' => 'platelets', 'volume_ml' => 55, 'expiry_profile' => 'platelets_5d', 'processing_decision' => 'rejected'],
        ];
        $this->process($attempt, $components);
        $this->assertDatabaseHas('blood_components', ['component_reference' => $components[0]['component_reference'], 'status' => 'Quarantined', 'expiry_rule_code' => 'red_cells_sagm_42d']);
        $collectionDate = CarbonImmutable::parse($collected['blood_unit']['completed_at'], 'UTC')->startOfDay();
        $rbc = DB::table('blood_components')->where('component_reference', $components[0]['component_reference'])->first();
        $platelets = DB::table('blood_components')->where('component_reference', $components[1]['component_reference'])->first();
        $this->assertSame($collectionDate->addDays(42)->endOfDay()->format('Y-m-d H:i:s.u'), CarbonImmutable::parse($rbc->expires_at, 'UTC')->format('Y-m-d H:i:s.u'));
        $this->assertSame($collectionDate->addDays(5)->endOfDay()->format('Y-m-d H:i:s.u'), CarbonImmutable::parse($platelets->expires_at, 'UTC')->format('Y-m-d H:i:s.u'));
        $this->recordLaboratory($attempt);
        $this->assertDatabaseHas('blood_components', ['component_reference' => $components[0]['component_reference'], 'status' => 'Quarantined']);

        $finished = $this->finalize($attempt);
        $this->assertSame('Passed', $finished['laboratory_result']['status']);
        $this->assertSame('Available', collect($finished['blood_unit']['components'])->firstWhere('component_reference', $components[0]['component_reference'])['status']);
        $this->assertSame('Rejected', collect($finished['blood_unit']['components'])->firstWhere('component_reference', $components[1]['component_reference'])['status']);
        $this->assertDatabaseHas('lab_test_results', ['donation_id' => $attempt['id'], 'recorded_by_staff_id' => $this->labTech['id'], 'finalized_by_staff_id' => $this->labTech['id']]);
        $this->assertDatabaseHas('donations', ['id' => $attempt['id'], 'status' => 'Released']);
        $available = DB::table('blood_components')->where('component_reference', $components[0]['component_reference'])->first();
        $this->assertTrue(app(StockEligibility::class)->isEligible(BloodComponent::find($available->id)));
        $this->assertFalse(app(StockEligibility::class)->isEligible(BloodComponent::where('component_reference', $components[1]['component_reference'])->first()));
    }

    public function test_laboratory_before_processing_uses_the_same_release_predicate(): void
    {
        $attempt = $this->createAttempt();
        $this->collect($attempt);
        $this->recordLaboratory($attempt);
        $this->finalize($attempt);
        $this->assertSame(0, DB::table('blood_components')->where('donation_id', $attempt['id'])->count());

        $finished = $this->process($attempt);
        $component = $finished['blood_unit']['components'][0];
        $this->assertSame('Available', $component['status']);
        $this->assertSame('Released', $finished['status']);
    }

    public function test_only_laboratory_authorized_staff_receive_screening_details(): void
    {
        $attempt = $this->createAttempt();
        $this->collect($attempt);
        $this->recordLaboratory($attempt);
        $url = '/api/v1/attempts/'.$attempt['id'];
        $reference = DB::table('donations')->where('id', $attempt['id'])->value('donation_reference');
        $referenceUrl = '/api/v1/attempts/reference/'.$reference;

        foreach ([$this->collector, $this->processor] as $actor) {
            $this->signIn($actor);
            $this->getJson($url)->assertOk()->assertJsonPath('data.attempt.laboratory_result', null);
            $this->getJson($referenceUrl)->assertOk()->assertJsonPath('data.attempt.laboratory_result', null);
        }

        $processed = $this->process($attempt);
        $this->assertNull($processed['laboratory_result']);
        $this->assertSame('Quarantined', $processed['blood_unit']['components'][0]['status']);

        $this->signIn($this->labTech);
        $this->getJson($url)->assertOk()->assertJsonPath('data.attempt.laboratory_result.results.hiv', 'negative');
        $this->getJson($referenceUrl)->assertOk()->assertJsonPath('data.attempt.laboratory_result.results.hiv', 'negative');
    }

    public function test_reactive_screen_requires_reason_and_blocks_every_component_without_deferring_donor(): void
    {
        $attempt = $this->createAttempt();
        $this->collect($attempt);
        $this->process($attempt);
        $this->recordLaboratory($attempt, ['hcv' => 'reactive']);
        $this->signIn($this->labTech);
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/laboratory/finalize', ['failure_reason' => ''])->assertUnprocessable();
        $this->assertDatabaseHas('lab_test_results', ['donation_id' => $attempt['id'], 'status' => 'Pending']);

        $finished = $this->finalize($attempt, 'Reactive result requires follow-up.');
        $this->assertSame('Failed', $finished['laboratory_result']['status']);
        $this->assertTrue($finished['laboratory_result']['requires_follow_up']);
        $this->assertSame('Eligible', $finished['assessment']['final_decision']);
        $this->assertDatabaseHas('blood_components', ['donation_id' => $attempt['id'], 'status' => 'Quarantined']);
        $this->assertDatabaseMissing('blood_components', ['donation_id' => $attempt['id'], 'status' => 'Available']);
        $this->assertDatabaseMissing('donations', ['id' => $attempt['id'], 'status' => 'Released']);
    }

    public function test_same_laboratory_technician_can_record_and_finalize_matching_samples(): void
    {
        $attempt = $this->createAttempt();
        $this->collect($attempt);
        $samples = DB::table('donation_samples')->where('donation_id', $attempt['id'])->orderBy('id')->pluck('sample_reference')->all();
        $body = ['sample_references' => ['FOREIGN-SAMPLE'], 'results' => ['hiv' => 'negative', 'hbv' => 'negative', 'hcv' => 'negative', 'syphilis' => 'negative'], 'abo_group' => 'O', 'rh_factor' => '+'];
        $this->signIn($this->labTech);
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/laboratory/results', $body)->assertUnprocessable();
        $this->assertDatabaseMissing('lab_test_results', ['donation_id' => $attempt['id']]);
        $body['sample_references'] = $samples;
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/laboratory/results', $body)->assertCreated();
        $this->signIn($this->processor);
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/laboratory/finalize', [])->assertForbidden();
        $this->signIn($this->labTech);
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/laboratory/finalize', [])->assertOk();
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/laboratory/finalize', [])->assertConflict();
    }

    public function test_missing_required_test_is_rejected_without_saving_result(): void
    {
        $attempt = $this->createAttempt();
        $this->collect($attempt);
        $samples = DB::table('donation_samples')->where('donation_id', $attempt['id'])->orderBy('id')->pluck('sample_reference')->all();
        $this->signIn($this->labTech);
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/laboratory/results', [
            'sample_references' => $samples, 'results' => ['hiv' => 'negative', 'hbv' => 'negative', 'hcv' => 'negative'], 'abo_group' => 'O', 'rh_factor' => '+',
        ])->assertUnprocessable();
        $this->assertDatabaseMissing('lab_test_results', ['donation_id' => $attempt['id']]);
    }

    public function test_failed_separation_requires_reason_and_creates_no_components(): void
    {
        $attempt = $this->createAttempt();
        $unit = $this->collect($attempt)['blood_unit'];
        $this->signIn($this->processor);
        $path = '/api/v1/attempts/'.$attempt['id'].'/processing';
        $this->postJson($path, ['bag_reference' => $unit['bag_reference'], 'outcome' => 'unsuccessful'])->assertUnprocessable();
        $this->postJson($path, ['bag_reference' => $unit['bag_reference'], 'outcome' => 'unsuccessful', 'failure_reason' => 'Synthetic separation issue'])
            ->assertOk()->assertJsonPath('data.attempt.blood_unit.separation_outcome', 'Unsuccessful');
        $this->assertDatabaseMissing('blood_components', ['donation_id' => $attempt['id']]);
    }

    public function test_bad_bag_negative_volume_and_duplicate_component_labels_are_rejected_atomically(): void
    {
        $attempt = $this->createAttempt();
        $unit = $this->collect($attempt)['blood_unit'];
        $this->signIn($this->processor);
        $path = '/api/v1/attempts/'.$attempt['id'].'/processing';
        $base = ['bag_reference' => $unit['bag_reference'], 'outcome' => 'successful', 'components' => [[
            'component_reference' => 'REL-BAD-'.bin2hex(random_bytes(4)), 'component_type' => 'platelets', 'volume_ml' => 0,
            'expiry_profile' => 'platelets_5d', 'processing_decision' => 'accepted',
        ]]];
        $this->postJson($path, array_replace_recursive($base, ['components' => [['volume_ml' => -1]]]))->assertUnprocessable();
        $duplicate = $base;
        $duplicate['components'][] = $duplicate['components'][0];
        $this->postJson($path, $duplicate)->assertUnprocessable();
        $wrongBag = array_replace($base, ['bag_reference' => 'OTHER-BAG']);
        $wrongBag['components'][0]['volume_ml'] = 50;
        $this->postJson($path, $wrongBag)->assertUnprocessable();
        $this->assertDatabaseMissing('blood_components', ['donation_id' => $attempt['id']]);
        $this->assertDatabaseHas('blood_units', ['donation_id' => $attempt['id'], 'separation_outcome' => null]);
    }

    public function test_bank_administrator_inherits_release_roles_inside_current_bank(): void
    {
        $admin = $this->createAccount('bank_administrator', $this->bank);
        $this->signIn($admin);
        $permissions = $this->getJson('/api/v1/session')->assertOk()->json('data.permissions');
        $this->assertContains('processing.manage', $permissions);
        $this->assertContains('laboratory.finalize', $permissions);

        $foreign = $this->createAttempt(70, $this->otherBank);
        $this->postJson('/api/v1/attempts/'.$foreign['id'].'/processing', [
            'bag_reference' => 'UNTRUSTED',
            'outcome' => 'unsuccessful',
            'failure_reason' => 'scope check fixture',
        ])->assertNotFound();
    }

    public function test_expiry_equality_allocation_and_disposal_exclude_stock(): void
    {
        $attempt = $this->createAttempt();
        $this->collect($attempt);
        $this->recordLaboratory($attempt);
        $this->finalize($attempt);
        $this->process($attempt);
        $component = DB::table('blood_components')->where('donation_id', $attempt['id'])->first();
        Carbon::setTestNow('2026-11-08 12:00:00.999998 UTC');
        try {
            DB::table('blood_components')->where('id', $component->id)->update(['expires_at' => '2026-11-08 12:00:00.999999']);
            $this->assertTrue(app(StockEligibility::class)->isEligible(BloodComponent::find($component->id)));
            Carbon::setTestNow('2026-11-08 12:00:00.999999 UTC');
            $this->assertFalse(app(StockEligibility::class)->isEligible(BloodComponent::find($component->id)));
            DB::table('blood_components')->where('id', $component->id)->update(['expires_at' => now()->addDay()->utc()]);
            $this->assertTrue(app(StockEligibility::class)->isEligible(BloodComponent::find($component->id)));
            DB::table('request_allocations')->insert(['request_id' => 1, 'blood_component_id' => $component->id, 'allocated_at' => now()]);
            $this->assertFalse(app(StockEligibility::class)->isEligible(BloodComponent::find($component->id)));
            DB::table('request_allocations')->where('blood_component_id', $component->id)->delete();
            DB::table('component_disposals')->insert(['blood_component_id' => $component->id, 'disposed_by_staff_id' => $this->labTech['id'], 'reason' => 'Synthetic test disposal', 'disposed_at' => now()]);
            $this->assertFalse(app(StockEligibility::class)->isEligible(BloodComponent::find($component->id)));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_component_expiry_uses_collection_day_and_selected_profile(): void
    {
        $attempt = $this->createAttempt();
        $collected = $this->collect($attempt);
        $components = [['component_reference' => 'REL-PLASMA-'.bin2hex(random_bytes(4)), 'component_type' => 'fresh_frozen_plasma',
            'volume_ml' => 200, 'expiry_profile' => 'fresh_frozen_plasma_1y', 'processing_decision' => 'accepted']];
        $processed = $this->process($attempt, $components);
        $collectionDate = CarbonImmutable::parse($collected['blood_unit']['completed_at'], 'UTC')->startOfDay();
        $expected = $collectionDate->addYear()->endOfDay();
        $component = DB::table('blood_components')->where('component_reference', $components[0]['component_reference'])->first();
        $actual = CarbonImmutable::parse($component->expires_at, 'UTC');
        $this->assertSame($expected->format('Y-m-d H:i:s.uP'), $actual->format('Y-m-d H:i:s.uP'));
    }
}
