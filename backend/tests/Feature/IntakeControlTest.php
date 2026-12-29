<?php

namespace Tests\Feature;

use Database\Seeders\SyntheticDomainSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class IntakeControlTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'Intake-test-only-!628';

    private array $reception;

    private array $screener;

    private int $bank;

    private int $otherBank;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('blood_bank_foundation_test', DB::connection()->getDatabaseName());
        $this->seed(SyntheticDomainSeeder::class);
        $this->bank = $this->bank('Intake A');
        $this->otherBank = $this->bank('Intake B');
        $this->reception = $this->account('receptionist', $this->bank);
        $this->screener = $this->account('donor_screener', $this->bank);
    }

    private function bank(string $name): int
    {
        return DB::table('blood_banks')->insertGetId(['public_id' => 'INTAKE-'.bin2hex(random_bytes(7)),
            'display_name' => $name, 'address' => 'Synthetic intake address', 'active' => true]);
    }

    private function account(string $role, ?int $bank = null): array
    {
        $id = DB::table('staff_accounts')->insertGetId(['name' => 'Intake '.$role,
            'email' => 'intake.'.bin2hex(random_bytes(8)).'@example.test',
            'password_hash' => Hash::make(self::PASSWORD), 'active' => true, 'created_at' => now()]);
        $scope = DB::table('roles')->where('code', $role)->value('scope');
        $assignment = DB::table('staff_assignments')->insertGetId(['staff_account_id' => $id,
            'role_id' => DB::table('roles')->where('code', $role)->value('id'), 'scope' => $scope,
            'blood_bank_id' => $scope === 'bank' ? $bank : null, 'hospital_id' => null,
            'assigned_by_staff_id' => $id, 'assigned_at' => now()]);

        return ['id' => $id, 'email' => DB::table('staff_accounts')->where('id', $id)->value('email'), 'assignment' => $assignment];
    }

    private function login(array $account): void
    {
        $this->postJson('/api/v1/logout');
        $this->postJson('/api/v1/login', ['email' => $account['email'], 'password' => self::PASSWORD])->assertOk();
    }

    private function input(array $changes = []): array
    {
        return array_replace(['full_name' => 'Synthetic Intake Donor '.++$this->sequence,
            'date_of_birth' => '1990-02-03', 'national_id' => 'ID-'.bin2hex(random_bytes(7)),
            'phone' => '+963 111 222 333', 'address' => 'Synthetic donor address'], $changes);
    }

    private function donor(array $changes = []): int
    {
        return DB::table('donor_profiles')->insertGetId(array_replace($this->input(), [
            'donor_reference' => 'INTAKE-D-'.bin2hex(random_bytes(7)), 'created_at' => now()], $changes));
    }

    private function attempt(int $donor, string $status = 'Pending', ?int $bank = null): int
    {
        return DB::table('donations')->insertGetId(['donation_reference' => 'INTAKE-A-'.bin2hex(random_bytes(7)),
            'donor_profile_id' => $donor, 'blood_bank_id' => $bank ?? $this->bank,
            'registered_by_staff_id' => $this->reception['id'], 'status' => $status, 'registered_at' => now()]);
    }

    private function assessment(array $changes = []): array
    {
        return array_replace(['answers' => ['identity_confirmed' => true, 'notes' => 'Synthetic manual assessment'],
            'weight_kg' => 70, 'hemoglobin_g_dl' => 14, 'systolic_bp_mmhg' => 120,
            'diastolic_bp_mmhg' => 80, 'pulse_bpm' => 72, 'temperature_c' => 36.8,
            'final_decision' => 'Eligible'], $changes);
    }

    public function test_unauthenticated_intake_routes_deny_without_writes(): void
    {
        $before = DB::table('donor_profiles')->count();
        $this->getJson('/api/v1/donors?q=someone')->assertUnauthorized();
        $this->postJson('/api/v1/donors', $this->input())->assertUnauthorized();
        $this->getJson('/api/v1/attempts')->assertUnauthorized();
        $this->assertSame($before, DB::table('donor_profiles')->count());
    }

    public function test_network_admin_has_no_inherited_bank_clinical_authority(): void
    {
        foreach (['network_administrator'] as $role) {
            $this->login($this->account($role, $this->bank));
            $this->getJson('/api/v1/donors?q=someone')->assertForbidden();
            $this->postJson('/api/v1/donors', $this->input())->assertForbidden();
            $this->getJson('/api/v1/attempts')->assertForbidden();
        }
    }

    public function test_bank_admin_inherits_reception_and_screening_only_in_current_bank(): void
    {
        $admin = $this->account('bank_administrator', $this->bank);
        $foreign = $this->attempt($this->donor(), 'Pending', $this->otherBank);
        $this->login($admin);
        $session = $this->getJson('/api/v1/session')->assertOk();
        $this->assertContains('donors.manage', $session->json('data.permissions'));
        $this->assertContains('screening.manage', $session->json('data.permissions'));
        $donor = $this->postJson('/api/v1/donors', $this->input())->assertCreated()->json('data.donor.id');
        $attempt = $this->postJson('/api/v1/donors/'.$donor.'/attempts')->assertCreated()->json('data.attempt.id');
        $this->postJson('/api/v1/attempts/'.$attempt.'/assessment', $this->assessment())->assertOk();
        $this->assertDatabaseHas('assessment_results', ['donation_id' => $attempt, 'assessed_by_staff_id' => $admin['id']]);
        $this->getJson('/api/v1/attempts/'.$foreign)->assertNotFound();
        $this->getJson('/api/v1/attempts/'.$foreign.'/ticket')->assertNotFound();
        $this->postJson('/api/v1/attempts/'.$foreign.'/assessment', $this->assessment())->assertNotFound();
        $this->getJson('/api/v1/blood-banks')->assertForbidden();
        DB::table('staff_assignments')->where('id', $admin['assignment'])->update(['removed_at' => now(), 'removed_by_staff_id' => $admin['id']]);
        $this->getJson('/api/v1/attempts')->assertForbidden();
        $this->postJson('/api/v1/donors', $this->input())->assertForbidden();
    }

    public function test_search_is_read_only_and_finds_exact_identity(): void
    {
        $id = $this->donor();
        $row = DB::table('donor_profiles')->where('id', $id)->first();
        $this->login($this->reception);
        $before = DB::table('donations')->count();
        $this->getJson('/api/v1/donors?q='.urlencode($row->national_id))->assertOk()->assertJsonPath('data.0.id', $id);
        $this->assertEquals($row, DB::table('donor_profiles')->where('id', $id)->first());
        $this->assertSame($before, DB::table('donations')->count());
    }

    public function test_invalid_search_does_not_disclose_profiles_or_write(): void
    {
        $this->login($this->reception);
        $before = DB::table('donor_profiles')->count();
        $this->getJson('/api/v1/donors?q=x')->assertUnprocessable();
        $this->getJson('/api/v1/donors?q=')->assertUnprocessable();
        $this->assertSame($before, DB::table('donor_profiles')->count());
    }

    public function test_new_profile_has_no_attempt_assessment_or_collection(): void
    {
        $this->login($this->reception);
        $input = $this->input();
        $before = [DB::table('donations')->count(), DB::table('assessment_results')->count(), DB::table('blood_units')->count()];
        $response = $this->postJson('/api/v1/donors', $input)->assertCreated()->assertJsonPath('data.existing', false);
        $this->assertDatabaseHas('donor_profiles', [
            'id' => $response->json('data.donor.id'),
            'full_name' => $input['full_name'],
            'national_id' => $input['national_id'],
            'address' => $input['address'],
        ]);
        $this->assertSame($before, [DB::table('donations')->count(), DB::table('assessment_results')->count(), DB::table('blood_units')->count()]);
    }

    public function test_existing_national_id_reuses_profile_without_overwriting(): void
    {
        $id = $this->donor();
        $row = DB::table('donor_profiles')->where('id', $id)->first();
        $this->login($this->reception);
        $before = DB::table('donor_profiles')->count();
        $this->postJson('/api/v1/donors', $this->input(['national_id' => $row->national_id]))
            ->assertOk()->assertJsonPath('data.existing', true)->assertJsonPath('data.donor.id', $id);
        $this->assertEquals($row, DB::table('donor_profiles')->where('id', $id)->first());
        $this->assertSame($before, DB::table('donor_profiles')->count());
    }

    public function test_registration_requires_national_id_and_address_without_creating_a_profile(): void
    {
        $this->login($this->reception);
        $before = DB::table('donor_profiles')->count();
        foreach (['national_id', 'address'] as $field) {
            $input = $this->input();
            unset($input[$field]);
            foreach ([$input, $input + [$field => null], $input + [$field => '   ']] as $invalid) {
                $this->postJson('/api/v1/donors', $invalid)->assertUnprocessable()
                    ->assertJsonStructure(['error' => ['fields' => [$field]]]);
            }
        }
        $this->assertSame($before, DB::table('donor_profiles')->count());
    }

    public function test_matching_name_and_birth_date_does_not_merge_new_and_historical_profiles(): void
    {
        $this->login($this->reception);
        $input = $this->input();
        $legacy = $this->donor(['full_name' => $input['full_name'], 'national_id' => null, 'address' => null]);
        $new = $this->postJson('/api/v1/donors', $input)->assertCreated()->json('data.donor.id');
        $this->assertNotSame($legacy, $new);
        $matches = $this->getJson('/api/v1/donors?q='.urlencode($input['full_name']))->assertOk()->json('data');
        $this->assertCount(2, $matches);
    }

    public function test_historical_profile_is_editable_with_null_national_id_and_address(): void
    {
        $id = $this->donor(['national_id' => null, 'address' => null]);
        $this->login($this->reception);
        $input = $this->input(['national_id' => null, 'address' => null, 'phone' => '+963 555 333 444']);
        $this->patchJson('/api/v1/donors/'.$id, $input)->assertOk();
        $this->assertDatabaseHas('donor_profiles', [
            'id' => $id, 'phone' => $input['phone'], 'national_id' => null, 'address' => null,
        ]);
    }

    public function test_profile_edit_retains_clinical_history(): void
    {
        $id = $this->donor();
        $attempt = $this->attempt($id, 'Eligible');
        $this->login($this->reception);
        $history = DB::table('donations')->where('id', $attempt)->first();
        $input = $this->input(['phone' => '+963 444 555 666']);
        $this->patchJson('/api/v1/donors/'.$id, $input)->assertOk();
        $this->assertDatabaseHas('donor_profiles', ['id' => $id, 'phone' => $input['phone']]);
        $this->assertEquals($history, DB::table('donations')->where('id', $attempt)->first());
    }

    public function test_invalid_contact_or_future_birth_date_preserves_profile(): void
    {
        $id = $this->donor();
        $row = DB::table('donor_profiles')->where('id', $id)->first();
        $this->login($this->reception);
        $this->patchJson('/api/v1/donors/'.$id, $this->input(['phone' => 'bad-contact']))->assertUnprocessable();
        $this->patchJson('/api/v1/donors/'.$id, $this->input(['date_of_birth' => now()->addDay()->toDateString()]))->assertUnprocessable();
        $this->assertEquals($row, DB::table('donor_profiles')->where('id', $id)->first());
    }

    public function test_duplicate_id_edit_cannot_merge_profiles(): void
    {
        $first = $this->donor();
        $second = $this->donor();
        $row = DB::table('donor_profiles')->where('id', $first)->first();
        $this->login($this->reception);
        $this->patchJson('/api/v1/donors/'.$second, $this->input(['national_id' => $row->national_id]))->assertConflict();
        $this->assertDatabaseHas('donor_profiles', ['id' => $first, 'national_id' => $row->national_id]);
    }

    public function test_global_identity_access_does_not_expose_another_bank_history(): void
    {
        $id = $this->donor();
        $foreign = $this->attempt($id, 'Pending', $this->otherBank);
        $reference = DB::table('donations')->where('id', $foreign)->value('donation_reference');
        $this->login($this->reception);
        $this->getJson('/api/v1/donors/'.$id)->assertOk()->assertJsonPath('data.donor.id', $id)->assertJsonCount(0, 'data.attempts')->assertDontSee($reference);
        foreach (['/attempts/'.$foreign, '/attempts/'.$foreign.'/ticket', '/attempts/reference/'.$reference] as $path) {
            $this->getJson('/api/v1'.$path)->assertNotFound()->assertDontSee($reference);
        }
    }

    public function test_new_attempt_is_pending_and_creates_no_assessment_or_unit(): void
    {
        $id = $this->donor();
        $this->login($this->reception);
        $response = $this->postJson('/api/v1/donors/'.$id.'/attempts')->assertCreated()->assertJsonPath('data.existing', false);
        $attempt = $response->json('data.attempt.id');
        $this->assertDatabaseHas('donations', ['id' => $attempt, 'donor_profile_id' => $id, 'blood_bank_id' => $this->bank, 'status' => 'Pending', 'registered_by_staff_id' => $this->reception['id']]);
        $this->assertDatabaseMissing('assessment_results', ['donation_id' => $attempt]);
        $this->assertDatabaseMissing('blood_units', ['donation_id' => $attempt]);
    }

    public function test_existing_same_bank_attempt_is_returned_without_second_write(): void
    {
        $id = $this->donor();
        $attempt = $this->attempt($id);
        $this->login($this->reception);
        $before = DB::table('donations')->where('id', $attempt)->first();
        $count = DB::table('donations')->count();
        $this->postJson('/api/v1/donors/'.$id.'/attempts')->assertOk()->assertJsonPath('data.existing', true)->assertJsonPath('data.attempt.id', $attempt);
        $this->assertSame($count, DB::table('donations')->count());
        $this->assertEquals($before, DB::table('donations')->where('id', $attempt)->first());
    }

    public function test_all_approved_active_states_block_cross_bank_attempt_without_disclosure(): void
    {
        $this->login($this->reception);
        foreach (['Pending', 'Eligible', 'Collecting'] as $status) {
            $id = $this->donor();
            $attempt = $this->attempt($id, $status, $this->otherBank);
            $reference = DB::table('donations')->where('id', $attempt)->value('donation_reference');
            $response = $this->postJson('/api/v1/donors/'.$id.'/attempts')->assertConflict()->assertDontSee($reference)->assertJsonMissingPath('data.attempt');
            $this->assertStringNotContainsString('Intake B', $response->getContent());
            $this->assertSame(1, DB::table('donations')->where('donor_profile_id', $id)->count());
        }
    }

    public function test_screener_cannot_create_or_edit_shared_profile(): void
    {
        $id = $this->donor();
        $this->login($this->screener);
        $this->postJson('/api/v1/donors', $this->input())->assertForbidden();
        $this->patchJson('/api/v1/donors/'.$id, $this->input())->assertForbidden();
        $this->postJson('/api/v1/donors/'.$id.'/attempts')->assertForbidden();
    }

    public function test_ticket_is_read_only_and_exact_attempt_reference(): void
    {
        $id = $this->donor();
        $attempt = $this->attempt($id);
        $this->login($this->reception);
        $row = DB::table('donations')->where('id', $attempt)->first();
        $this->getJson('/api/v1/attempts/'.$attempt.'/ticket')->assertOk()->assertJsonPath('data.attempt_id', $attempt)->assertJsonPath('data.donation_reference', $row->donation_reference)->assertJsonMissingPath('data.assessment');
        $this->assertEquals($row, DB::table('donations')->where('id', $attempt)->first());
        $this->getJson('/api/v1/attempts/'.$attempt)->assertOk();
    }

    public function test_receptionist_cannot_finalize_assessment(): void
    {
        $attempt = $this->attempt($this->donor());
        $this->login($this->reception);
        $this->postJson('/api/v1/attempts/'.$attempt.'/assessment', $this->assessment())->assertForbidden();
        $this->assertDatabaseMissing('assessment_results', ['donation_id' => $attempt]);
    }

    public function test_eligible_manual_assessment_moves_queue_without_collection(): void
    {
        $attempt = $this->attempt($this->donor());
        $this->login($this->screener);
        $this->postJson('/api/v1/attempts/'.$attempt.'/assessment', $this->assessment())->assertOk()
            ->assertJsonMissingPath('data.attempt.assessment.answers.abo_group')
            ->assertJsonMissingPath('data.attempt.assessment.answers.rh_factor');
        $this->assertDatabaseHas('assessment_results', ['donation_id' => $attempt, 'final_decision' => 'Eligible', 'assessed_by_staff_id' => $this->screener['id']]);
        $this->assertDatabaseHas('donations', ['id' => $attempt, 'status' => 'Eligible']);
        $this->assertDatabaseMissing('blood_units', ['donation_id' => $attempt]);
        $this->getJson('/api/v1/attempts?queue=collection')->assertOk()->assertJsonFragment(['id' => $attempt]);
        $this->getJson('/api/v1/attempts?queue=screening')->assertOk()->assertJsonMissing(['donation_reference' => DB::table('donations')->where('id', $attempt)->value('donation_reference')]);
    }

    public function test_screening_blood_type_is_optional_and_saved_with_the_assessment_answers(): void
    {
        $this->login($this->screener);
        foreach ([['abo_group' => 'AB', 'rh_factor' => '-'], ['abo_group' => 'O'], ['rh_factor' => '+']] as $typing) {
            $attempt = $this->attempt($this->donor());
            $answers = $typing + $this->assessment()['answers'];
            $this->postJson('/api/v1/attempts/'.$attempt.'/assessment', $this->assessment(['answers' => $answers]))
                ->assertOk()->assertJsonPath('data.attempt.status', 'Eligible');
            $saved = $this->getJson('/api/v1/attempts/'.$attempt)->assertOk()
                ->json('data.attempt.assessment.answers');
            $this->assertEquals($answers, $saved);
            $this->assertDatabaseMissing('lab_test_results', ['donation_id' => $attempt]);
        }
    }

    public function test_invalid_screening_blood_type_does_not_save_or_move_the_attempt(): void
    {
        $this->login($this->screener);
        $attempt = $this->attempt($this->donor());
        foreach (['abo_group' => 'X', 'rh_factor' => 'unknown'] as $field => $value) {
            $answers = [$field => $value] + $this->assessment()['answers'];
            $this->postJson('/api/v1/attempts/'.$attempt.'/assessment', $this->assessment(['answers' => $answers]))
                ->assertUnprocessable()->assertJsonStructure(['error' => ['fields' => ['answers.'.$field]]]);
            $this->assertDatabaseMissing('assessment_results', ['donation_id' => $attempt]);
            $this->assertDatabaseHas('donations', ['id' => $attempt, 'status' => 'Pending']);
        }
    }

    public function test_missing_deferral_reason_preserves_state_and_no_assessment(): void
    {
        $attempt = $this->attempt($this->donor());
        $this->login($this->screener);
        $this->postJson('/api/v1/attempts/'.$attempt.'/assessment', $this->assessment(['final_decision' => 'Deferred', 'deferral_type' => 'temporary', 'deferral_until' => now()->addDay()->toDateString()]))
            ->assertUnprocessable()->assertJsonStructure(['error' => ['fields' => ['deferral_reason']]]);
        $this->assertDatabaseHas('donations', ['id' => $attempt, 'status' => 'Pending']);
        $this->assertDatabaseMissing('assessment_results', ['donation_id' => $attempt]);
    }

    public function test_temporary_and_permanent_deferral_have_structural_date_rules(): void
    {
        $this->login($this->screener);
        foreach ([['temporary', null], ['temporary', now()->toDateString()], ['permanent', now()->addDay()->toDateString()]] as [$type, $date]) {
            $attempt = $this->attempt($this->donor());
            $this->postJson('/api/v1/attempts/'.$attempt.'/assessment', $this->assessment(['final_decision' => 'Deferred', 'deferral_type' => $type, 'deferral_reason' => 'Synthetic manual reason', 'deferral_until' => $date]))->assertUnprocessable();
            $this->assertDatabaseMissing('assessment_results', ['donation_id' => $attempt]);
        }
        foreach (['temporary', 'permanent'] as $type) {
            $attempt = $this->attempt($this->donor());
            $this->postJson('/api/v1/attempts/'.$attempt.'/assessment', $this->assessment(['final_decision' => 'Deferred', 'deferral_type' => $type, 'deferral_reason' => 'Synthetic manual reason', 'deferral_until' => $type === 'temporary' ? now()->addDays(2)->toDateString() : null]))->assertOk();
            $this->assertDatabaseHas('donations', ['id' => $attempt, 'status' => 'assessment_deferred']);
        }
    }

    public function test_measurement_validation_is_structural_not_automated_clinical_decision(): void
    {
        $this->login($this->screener);
        $invalid = $this->attempt($this->donor());
        $this->postJson('/api/v1/attempts/'.$invalid.'/assessment', $this->assessment(['weight_kg' => -1]))->assertUnprocessable();
        $this->assertDatabaseMissing('assessment_results', ['donation_id' => $invalid]);
        $missing = $this->assessment();
        unset($missing['pulse_bpm']);
        $this->postJson('/api/v1/attempts/'.$invalid.'/assessment', $missing)->assertUnprocessable();
        $manual = $this->attempt($this->donor());
        $this->postJson('/api/v1/attempts/'.$manual.'/assessment', $this->assessment(['weight_kg' => 1, 'hemoglobin_g_dl' => 1]))->assertOk();
        $this->assertDatabaseHas('assessment_results', ['donation_id' => $manual, 'final_decision' => 'Eligible']);
    }

    public function test_decimal_measurements_cannot_round_to_zero_or_lose_precision(): void
    {
        $attempt = $this->attempt($this->donor());
        $this->login($this->screener);
        foreach (['weight_kg', 'hemoglobin_g_dl', 'temperature_c'] as $field) {
            foreach ([0.00001, 1.12345] as $value) {
                $this->postJson('/api/v1/attempts/'.$attempt.'/assessment', $this->assessment([$field => $value]))->assertUnprocessable();
                $this->assertDatabaseMissing('assessment_results', ['donation_id' => $attempt]);
                $this->assertDatabaseHas('donations', ['id' => $attempt, 'status' => 'Pending']);
            }
        }
    }

    public function test_eligible_rejects_deferral_fields_and_finalization_cannot_be_replaced(): void
    {
        $attempt = $this->attempt($this->donor());
        $this->login($this->screener);
        $this->postJson('/api/v1/attempts/'.$attempt.'/assessment', $this->assessment(['deferral_reason' => 'not applicable']))->assertUnprocessable();
        $this->postJson('/api/v1/attempts/'.$attempt.'/assessment', $this->assessment())->assertOk();
        $row = DB::table('assessment_results')->where('donation_id', $attempt)->first();
        $this->postJson('/api/v1/attempts/'.$attempt.'/assessment', $this->assessment(['final_decision' => 'Deferred', 'deferral_type' => 'permanent', 'deferral_reason' => 'later']))->assertConflict();
        $this->assertEquals($row, DB::table('assessment_results')->where('donation_id', $attempt)->first());
    }

    public function test_foreign_screener_cannot_read_or_finalize_attempt(): void
    {
        $attempt = $this->attempt($this->donor());
        $this->login($this->account('donor_screener', $this->otherBank));
        $this->getJson('/api/v1/attempts/'.$attempt)->assertNotFound();
        $this->postJson('/api/v1/attempts/'.$attempt.'/assessment', $this->assessment())->assertNotFound();
        $this->assertDatabaseMissing('assessment_results', ['donation_id' => $attempt]);
    }

    public function test_revoked_assignment_and_inactive_bank_stop_current_session_intake(): void
    {
        $id = $this->donor();
        $this->login($this->reception);
        DB::table('staff_assignments')->where('id', $this->reception['assignment'])->update(['removed_at' => now(), 'removed_by_staff_id' => $this->screener['id']]);
        $this->postJson('/api/v1/donors/'.$id.'/attempts')->assertForbidden();
        $this->login($this->screener);
        DB::table('blood_banks')->where('id', $this->bank)->update(['active' => false]);
        $this->getJson('/api/v1/attempts')->assertForbidden();
    }

    public function test_nonempty_national_id_matching_is_exact_case_sensitive(): void
    {
        $this->login($this->reception);
        $first = $this->postJson('/api/v1/donors', $this->input(['national_id' => 'EXACT-Abc-123']))->assertCreated()->json('data.donor.id');
        $second = $this->postJson('/api/v1/donors', $this->input(['national_id' => 'EXACT-abc-123']))->assertCreated()->json('data.donor.id');
        $this->assertNotSame($first, $second);
    }

    public function test_national_id_zero_is_an_exact_nonempty_identity(): void
    {
        $this->login($this->reception);
        $first = $this->postJson('/api/v1/donors', $this->input(['national_id' => '0']))->assertCreated()->json('data.donor.id');
        $this->postJson('/api/v1/donors', $this->input(['national_id' => '0']))->assertOk()->assertJsonPath('data.existing', true)->assertJsonPath('data.donor.id', $first);
        $this->assertSame(1, DB::table('donor_profiles')->where('national_id', '0')->count());
    }

    public function test_client_actor_and_bank_fields_cannot_override_current_authority(): void
    {
        $donor = $this->donor();
        $this->login($this->reception);
        $response = $this->postJson('/api/v1/donors/'.$donor.'/attempts', ['blood_bank_id' => $this->otherBank, 'registered_by_staff_id' => $this->screener['id']]);
        $this->assertContains($response->status(), [201, 422]);
        if ($response->status() === 201) {
            $this->assertDatabaseHas('donations', ['id' => $response->json('data.attempt.id'), 'blood_bank_id' => $this->bank, 'registered_by_staff_id' => $this->reception['id']]);
        }
        $this->assertDatabaseMissing('donations', ['donor_profile_id' => $donor, 'blood_bank_id' => $this->otherBank]);
    }

    public function test_assessment_insert_failure_rolls_back_queue_and_assessment(): void
    {
        $attempt = $this->attempt($this->donor());
        $this->login($this->screener);
        DB::listen(function ($query) {
            if (str_starts_with(strtolower($query->sql), 'insert into `assessment_results`')) {
                throw new \RuntimeException('Synthetic database write failure; no patient data.');
            }
        });
        $response = $this->postJson('/api/v1/attempts/'.$attempt.'/assessment', $this->assessment());
        $this->assertGreaterThanOrEqual(500, $response->status());
        $this->assertDatabaseMissing('assessment_results', ['donation_id' => $attempt]);
        $this->assertDatabaseHas('donations', ['id' => $attempt, 'status' => 'Pending']);
        $response->assertDontSee('Synthetic database write failure')->assertJsonMissingPath('trace');
    }

    public function test_browser_mutation_needs_csrf_token(): void
    {
        $this->login($this->reception);
        $before = DB::table('donor_profiles')->count();
        $this->app->instance('env', 'local');
        $this->postJson('/api/v1/donors', $this->input())->assertStatus(419);
        $this->assertSame($before, DB::table('donor_profiles')->count());
    }
}
