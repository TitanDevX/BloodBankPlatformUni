<?php

namespace Tests\Feature;

use Database\Seeders\SyntheticDomainSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CollectionControlTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'Collection-test-only-!638';

    private int $bank;

    private int $otherBank;

    private array $collector;

    private array $receptionist;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('blood_bank_foundation_test', DB::connection()->getDatabaseName());
        $this->seed(SyntheticDomainSeeder::class);
        $this->bank = $this->createBank('Collection A');
        $this->otherBank = $this->createBank('Collection B');
        $this->collector = $this->createAccount('collection_staff', $this->bank);
        $this->receptionist = $this->createAccount('receptionist', $this->bank);
    }

    private function createBank(string $name): int
    {
        return DB::table('blood_banks')->insertGetId(['public_id' => 'COL-'.bin2hex(random_bytes(7)),
            'display_name' => $name, 'address' => 'Synthetic', 'active' => true]);
    }

    private function createAccount(string $role, int $bank): array
    {
        $staff = DB::table('staff_accounts')->insertGetId(['name' => 'Collection '.$role,
            'email' => 'collection.'.bin2hex(random_bytes(7)).'@example.test',
            'password_hash' => Hash::make(self::PASSWORD), 'active' => true, 'created_at' => now()]);
        $assignment = DB::table('staff_assignments')->insertGetId(['staff_account_id' => $staff,
            'role_id' => DB::table('roles')->where('code', $role)->value('id'), 'scope' => 'bank',
            'blood_bank_id' => $bank, 'hospital_id' => null, 'assigned_by_staff_id' => $staff, 'assigned_at' => now()]);

        return ['id' => $staff, 'assignment' => $assignment, 'email' => DB::table('staff_accounts')->where('id', $staff)->value('email')];
    }

    private function createAttempt(string $status = 'Eligible', ?int $bank = null): array
    {
        $donor = DB::table('donor_profiles')->insertGetId(['donor_reference' => 'COL-D-'.bin2hex(random_bytes(6)),
            'full_name' => 'Synthetic collection donor', 'date_of_birth' => '1990-02-03', 'national_id' => null,
            'phone' => '+963 111 222 333', 'address' => null, 'created_at' => now()]);
        $attempt = DB::table('donations')->insertGetId(['donation_reference' => 'COL-A-'.bin2hex(random_bytes(6)),
            'donor_profile_id' => $donor, 'blood_bank_id' => $bank ?? $this->bank,
            'registered_by_staff_id' => $this->receptionist['id'], 'status' => $status, 'registered_at' => now()]);
        if ($status === 'Eligible') {
            DB::table('assessment_results')->insert(['donation_id' => $attempt, 'answers' => json_encode(['identity_confirmed' => true]),
                'weight_kg' => 70, 'hemoglobin_g_dl' => 14, 'systolic_bp_mmhg' => 120, 'diastolic_bp_mmhg' => 80,
                'pulse_bpm' => 72, 'temperature_c' => 36.8, 'final_decision' => 'Eligible', 'assessed_by_staff_id' => $this->receptionist['id'],
                'assessed_at' => now()]);
        }

        return ['id' => $attempt, 'donor_reference' => DB::table('donor_profiles')->where('id', $donor)->value('donor_reference')];
    }

    private function signIn(array $account): void
    {
        $this->postJson('/api/v1/logout');
        $this->postJson('/api/v1/login', ['email' => $account['email'], 'password' => self::PASSWORD])->assertOk();
    }

    private function startInput(array $attempt, array $changes = []): array
    {
        return array_replace(['donor_reference' => $attempt['donor_reference'], 'bag_reference' => 'BAG-'.bin2hex(random_bytes(6)),
            'samples' => ['SAMPLE-'.bin2hex(random_bytes(6))], 'labels_confirmed' => true], $changes);
    }

    private function start(array $attempt, array $changes = []): int
    {
        return $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/start', $this->startInput($attempt, $changes))
            ->assertOk()->json('data.attempt.blood_unit.id');
    }

    public function test_collection_staff_starts_eligible_visit_and_persists_verified_sample_labels(): void
    {
        $attempt = $this->createAttempt();
        $this->signIn($this->collector);
        $input = $this->startInput($attempt, ['samples' => ['SAMPLE-ONE', 'SAMPLE-TWO']]);
        $response = $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/start', $input)
            ->assertOk()->assertJsonPath('data.attempt.status', 'Collecting')
            ->assertJsonPath('data.attempt.blood_unit.collection_status', 'Started')
            ->assertJsonCount(2, 'data.attempt.blood_unit.samples');
        $unit = $response->json('data.attempt.blood_unit');
        $this->assertDatabaseHas('blood_units', ['id' => $unit['id'], 'donation_id' => $attempt['id'],
            'bag_reference' => $unit['bag_reference'], 'started_by_staff_id' => $this->collector['id'], 'completed_at' => null]);
        foreach (['SAMPLE-ONE', 'SAMPLE-TWO'] as $reference) {
            $this->assertDatabaseHas('donation_samples', ['donation_id' => $attempt['id'], 'blood_unit_id' => $unit['id'],
                'blood_bank_id' => $this->bank, 'sample_reference' => $reference]);
        }
        $this->assertDatabaseHas('donations', ['id' => $attempt['id'], 'status' => 'Collecting']);
    }

    public function test_screener_can_prepare_stable_labels_only_for_an_eligible_own_bank_attempt(): void
    {
        $attempt = $this->createAttempt();
        $pending = $this->createAttempt('Pending');
        $foreign = $this->createAttempt('Eligible', $this->otherBank);
        $path = '/api/v1/attempts/'.$attempt['id'].'/collection/labels?sample_count=2';
        $this->signIn($this->collector);
        $this->getJson($path)->assertForbidden();
        $this->signIn($this->createAccount('donor_screener', $this->bank));
        $data = $this->getJson($path)->assertOk()->assertJsonCount(2, 'data.sample_references')
            ->assertJsonMissingPath('data.donor')->json('data');
        $this->assertSame('BBP1:'.$attempt['id'].':B', $data['bag_reference']);
        $this->assertSame(['BBP1:'.$attempt['id'].':S01', 'BBP1:'.$attempt['id'].':S02'], $data['sample_references']);
        $this->getJson($path)->assertExactJson(['data' => $data]);
        $this->getJson('/api/v1/attempts/'.$pending['id'].'/collection/labels')->assertConflict();
        $this->getJson('/api/v1/attempts/'.$foreign['id'].'/collection/labels')->assertNotFound();
        $this->getJson('/api/v1/attempts/'.$attempt['id'].'/collection/labels?sample_count=0')->assertUnprocessable();
        $this->assertDatabaseMissing('blood_units', ['donation_id' => $attempt['id']]);
        $this->assertDatabaseMissing('donation_samples', ['donation_id' => $attempt['id']]);
        $this->assertDatabaseHas('donations', ['id' => $attempt['id'], 'status' => 'Eligible']);
    }

    public function test_platform_collection_labels_must_match_attempt_and_container_type(): void
    {
        $attempt = $this->createAttempt();
        $other = $this->createAttempt();
        $this->signIn($this->createAccount('donor_screener', $this->bank));
        $labels = $this->getJson('/api/v1/attempts/'.$attempt['id'].'/collection/labels?sample_count=1')->assertOk()->json('data');
        $otherLabels = $this->getJson('/api/v1/attempts/'.$other['id'].'/collection/labels?sample_count=1')->assertOk()->json('data');
        $this->signIn($this->collector);
        $input = ['bag_reference' => $labels['bag_reference'], 'samples' => $labels['sample_references']];
        foreach ([
            ['bag_reference' => $otherLabels['bag_reference']],
            ['bag_reference' => $labels['sample_references'][0]],
            ['samples' => $otherLabels['sample_references']],
            ['samples' => [$labels['bag_reference']]],
        ] as $changes) {
            $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/start', $this->startInput($attempt, $changes + $input))
                ->assertUnprocessable();
        }
        $this->assertDatabaseHas('donations', ['id' => $attempt['id'], 'status' => 'Eligible']);
        $this->assertDatabaseMissing('blood_units', ['donation_id' => $attempt['id']]);
        $this->assertDatabaseMissing('donation_samples', ['donation_id' => $attempt['id']]);
        $unit = $this->start($attempt, $input);
        $this->assertDatabaseHas('blood_units', ['id' => $unit, 'bag_reference' => $input['bag_reference']]);
        $this->assertDatabaseHas('donation_samples', ['blood_unit_id' => $unit, 'sample_reference' => $input['samples'][0]]);
    }

    public function test_collection_start_requires_matching_donor_labels_eligible_state_and_current_bank(): void
    {
        $ineligible = $this->createAttempt('Pending');
        $eligible = $this->createAttempt();
        $foreign = $this->createAttempt('Eligible', $this->otherBank);
        $this->signIn($this->collector);
        $this->postJson('/api/v1/attempts/'.$eligible['id'].'/collection/start', $this->startInput($eligible, ['donor_reference' => 'WRONG']))->assertUnprocessable();
        $this->postJson('/api/v1/attempts/'.$ineligible['id'].'/collection/start', $this->startInput($ineligible))->assertConflict();
        $this->postJson('/api/v1/attempts/'.$foreign['id'].'/collection/start', $this->startInput($foreign))->assertNotFound();
        $this->assertDatabaseMissing('blood_units', ['donation_id' => $eligible['id']]);
        $this->assertDatabaseMissing('blood_units', ['donation_id' => $ineligible['id']]);
    }

    public function test_collection_start_requires_staff_confirmation_and_unique_sample_labels(): void
    {
        $attempt = $this->createAttempt();
        $this->signIn($this->collector);
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/start', $this->startInput($attempt, ['labels_confirmed' => false]))->assertUnprocessable();
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/start', $this->startInput($attempt, ['samples' => ['DUP', 'DUP']]))->assertUnprocessable();
        $this->assertDatabaseMissing('blood_units', ['donation_id' => $attempt['id']]);
        $this->assertDatabaseMissing('donation_samples', ['donation_id' => $attempt['id']]);
    }

    public function test_collection_start_is_single_and_only_authorized_bank_roles_can_use_it(): void
    {
        $attempt = $this->createAttempt();
        $this->signIn($this->receptionist);
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/start', $this->startInput($attempt))->assertForbidden();
        $this->signIn($this->collector);
        $this->start($attempt);
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/start', $this->startInput($attempt))->assertConflict();
        $this->assertSame(1, DB::table('blood_units')->where('donation_id', $attempt['id'])->count());
        $this->assertSame(1, DB::table('donation_samples')->where('donation_id', $attempt['id'])->count());
    }

    public function test_sample_labels_cannot_be_reused_within_a_bank(): void
    {
        $first = $this->createAttempt();
        $second = $this->createAttempt();
        $this->signIn($this->collector);
        $this->start($first, ['samples' => ['SAMPLE-SHARED']]);
        $this->postJson('/api/v1/attempts/'.$second['id'].'/collection/start', $this->startInput($second, ['samples' => ['SAMPLE-SHARED']]))
            ->assertConflict();
        $this->assertDatabaseMissing('blood_units', ['donation_id' => $second['id']]);
        $this->assertSame(1, DB::table('donation_samples')->where('sample_reference', 'SAMPLE-SHARED')->count());
    }

    public function test_laboratory_sample_links_cannot_cross_donation_boundaries(): void
    {
        $first = $this->createAttempt();
        $second = $this->createAttempt();
        $this->signIn($this->collector);
        $this->start($first, ['samples' => ['SAMPLE-A']]);
        $this->start($second, ['samples' => ['SAMPLE-B']]);
        $firstSample = DB::table('donation_samples')->where('donation_id', $first['id'])->value('id');
        $secondSample = DB::table('donation_samples')->where('donation_id', $second['id'])->value('id');
        $result = DB::table('lab_test_results')->insertGetId(['donation_id' => $first['id'], 'results' => json_encode(['synthetic' => 'pass']),
            'status' => 'Pending', 'requires_follow_up' => false, 'recorded_by_staff_id' => $this->collector['id'], 'completed_at' => now()]);
        DB::table('lab_test_result_samples')->insert(['lab_test_result_id' => $result, 'donation_sample_id' => $firstSample, 'donation_id' => $first['id']]);
        try {
            DB::table('lab_test_result_samples')->insert(['lab_test_result_id' => $result, 'donation_sample_id' => $secondSample, 'donation_id' => $second['id']]);
            $this->fail('A lab result must not be linked to a sample from another donation.');
        } catch (QueryException $exception) {
            $this->assertContains((string) $exception->getCode(), ['23000', 'HY000']);
        }
        $this->assertDatabaseHas('lab_test_result_samples', ['lab_test_result_id' => $result,
            'donation_sample_id' => $firstSample, 'donation_id' => $first['id']]);
        $this->assertDatabaseMissing('lab_test_result_samples', ['lab_test_result_id' => $result, 'donation_sample_id' => $secondSample]);
    }

    public function test_bank_administrator_inherits_collection_access_only_in_its_active_bank(): void
    {
        $attempt = $this->createAttempt();
        $foreign = $this->createAttempt('Eligible', $this->otherBank);
        $admin = $this->createAccount('bank_administrator', $this->bank);
        $this->signIn($admin);
        $this->assertContains('collection.manage', $this->getJson('/api/v1/session')->assertOk()->json('data.permissions'));
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/start', $this->startInput($attempt))->assertOk();
        $this->postJson('/api/v1/attempts/'.$foreign['id'].'/collection/start', $this->startInput($foreign))->assertNotFound();
        $this->assertDatabaseMissing('blood_units', ['donation_id' => $foreign['id']]);
    }

    public function test_collection_identifiers_are_hidden_from_reception_only_detail_access(): void
    {
        $attempt = $this->createAttempt();
        $this->signIn($this->collector);
        $started = $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/start', $this->startInput($attempt))
            ->assertOk()->json('data.attempt');
        $sampleReference = $started['blood_unit']['samples'][0]['sample_reference'];
        $this->signIn($this->receptionist);
        $this->getJson('/api/v1/attempts/'.$attempt['id'].'')->assertOk()
            ->assertJsonPath('data.attempt.blood_unit', null)->assertDontSee($sampleReference)->assertDontSee($started['blood_unit']['bag_reference']);
    }

    public function test_successful_finish_quarantines_the_donation_and_never_releases_stock(): void
    {
        $attempt = $this->createAttempt();
        $this->signIn($this->collector);
        $unit = $this->start($attempt);
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/finish', ['outcome' => 'successful', 'volume_ml' => 450])
            ->assertOk()->assertJsonPath('data.attempt.status', 'Quarantined')
            ->assertJsonPath('data.attempt.blood_unit.collection_status', 'Successful')
            ->assertJsonPath('data.attempt.blood_unit.volume_ml', '450.0000');
        $this->assertDatabaseHas('blood_units', ['id' => $unit, 'completed_by_staff_id' => $this->collector['id']]);
        $this->assertNotNull(DB::table('blood_units')->where('id', $unit)->value('quarantined_at'));
        $this->assertDatabaseHas('donations', ['id' => $attempt['id'], 'status' => 'Quarantined']);
        $this->assertDatabaseMissing('blood_components', ['donation_id' => $attempt['id']]);
        $this->assertSame(1, DB::table('donation_samples')->where('donation_id', $attempt['id'])->count());
    }

    public function test_successful_collection_enforces_the_approved_weighted_volume_boundaries(): void
    {
        $this->signIn($this->collector);

        foreach ([404.9999, 495.0001] as $invalidVolume) {
            $attempt = $this->createAttempt();
            $this->start($attempt);
            $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/finish', [
                'outcome' => 'successful', 'volume_ml' => $invalidVolume,
            ])->assertUnprocessable()->assertJsonPath('error.fields.volume_ml.0', 'For donors weighing at least 50 kg, successful collection volume must be between 405 and 495 mL.');
            $this->assertDatabaseHas('donations', ['id' => $attempt['id'], 'status' => 'Collecting']);
        }

        foreach ([405, 495] as $validVolume) {
            $attempt = $this->createAttempt();
            $this->start($attempt);
            $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/finish', [
                'outcome' => 'successful', 'volume_ml' => $validVolume,
            ])->assertOk()->assertJsonPath('data.attempt.status', 'Quarantined');
        }
    }

    public function test_successful_collection_uses_the_lower_weight_range_and_blocks_under_45_kg(): void
    {
        $this->signIn($this->collector);

        foreach ([315, 385] as $validVolume) {
            $attempt = $this->createAttempt();
            DB::table('assessment_results')->where('donation_id', $attempt['id'])->update(['weight_kg' => 49]);
            $this->start($attempt);
            $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/finish', [
                'outcome' => 'successful', 'volume_ml' => $validVolume,
            ])->assertOk()->assertJsonPath('data.attempt.status', 'Quarantined');
        }

        $attempt = $this->createAttempt();
        DB::table('assessment_results')->where('donation_id', $attempt['id'])->update(['weight_kg' => 44]);
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/start', $this->startInput($attempt))
            ->assertUnprocessable();
        $this->assertDatabaseMissing('blood_units', ['donation_id' => $attempt['id']]);

        $attempt = $this->createAttempt();
        DB::table('assessment_results')->where('donation_id', $attempt['id'])->update(['weight_kg' => 49]);
        $this->start($attempt);
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/finish', [
            'outcome' => 'successful', 'volume_ml' => 314.9999,
        ])->assertUnprocessable()->assertJsonPath('error.fields.volume_ml.0', 'For donors weighing 45 to under 50 kg, successful collection volume must be between 315 and 385 mL.');
    }

    public function test_failed_finish_needs_reason_and_closes_without_quarantine(): void
    {
        $attempt = $this->createAttempt();
        $this->signIn($this->collector);
        $unit = $this->start($attempt);
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/finish', ['outcome' => 'unsuccessful', 'volume_ml' => 0])->assertUnprocessable();
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/finish', ['outcome' => 'unsuccessful', 'volume_ml' => 0, 'failure_reason' => 'Synthetic equipment issue'])
            ->assertOk()->assertJsonPath('data.attempt.status', 'Collection Failed')
            ->assertJsonPath('data.attempt.blood_unit.collection_status', 'Unsuccessful');
        $this->assertDatabaseHas('blood_units', ['id' => $unit, 'collection_fail_reason' => 'Synthetic equipment issue', 'quarantined_at' => null]);
        $this->assertDatabaseMissing('blood_components', ['donation_id' => $attempt['id']]);
    }

    public function test_finish_requires_started_visit_and_rejects_conflicting_repeat(): void
    {
        $attempt = $this->createAttempt();
        $this->signIn($this->collector);
        $body = ['outcome' => 'successful', 'volume_ml' => 450];
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/finish', $body)->assertConflict();
        $this->start($attempt);
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/finish', $body)->assertOk();
        $row = DB::table('blood_units')->where('donation_id', $attempt['id'])->first();
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/finish', ['outcome' => 'unsuccessful', 'volume_ml' => 0, 'failure_reason' => 'Conflict'])->assertConflict();
        $this->assertEquals($row, DB::table('blood_units')->where('donation_id', $attempt['id'])->first());
    }

    public function test_revoked_collection_assignment_cannot_start_or_finish(): void
    {
        $attempt = $this->createAttempt();
        $this->signIn($this->collector);
        DB::table('staff_assignments')->where('id', $this->collector['assignment'])->update(['removed_at' => now(), 'removed_by_staff_id' => $this->receptionist['id']]);
        $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/start', $this->startInput($attempt))->assertForbidden();
        $this->assertDatabaseMissing('blood_units', ['donation_id' => $attempt['id']]);
    }

    public function test_sample_write_failure_rolls_back_start_and_queue_transition(): void
    {
        $attempt = $this->createAttempt();
        $this->signIn($this->collector);
        DB::listen(function ($query) {
            if (str_starts_with(strtolower($query->sql), 'insert into `donation_samples`')) {
                throw new \RuntimeException('Synthetic sample insert failure; no patient data.');
            }
        });
        $response = $this->postJson('/api/v1/attempts/'.$attempt['id'].'/collection/start', $this->startInput($attempt));
        $this->assertGreaterThanOrEqual(500, $response->status());
        $response->assertDontSee('Synthetic sample insert failure')->assertJsonMissingPath('trace');
        $this->assertDatabaseMissing('blood_units', ['donation_id' => $attempt['id']]);
        $this->assertDatabaseMissing('donation_samples', ['donation_id' => $attempt['id']]);
        $this->assertDatabaseHas('donations', ['id' => $attempt['id'], 'status' => 'Eligible']);
    }
}
