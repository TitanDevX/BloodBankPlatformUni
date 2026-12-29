<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaIntegrityTest extends TestCase
{
    private const TABLES = ['requests', 'hospitals', 'blood_units', 'request_allocations', 'component_disposals', 'blood_components', 'donor_profiles', 'staff_accounts', 'roles', 'staff_assignments', 'donations', 'blood_banks', 'lab_test_results', 'assessment_results', 'forecast_runs', 'demand_forecasts', 'donation_samples', 'lab_test_result_samples'];

    private const FIELDS = [
        'requests' => 'id request_reference hospital_id patient_reference submitted_by_staff_id component_type abo_group rh_factor quantity_units needed_by_at urgency delivery_location requester_contact status submitted_at addressed_bank_id matched_at matching_policy_version accepted_bank_id accepted_by_staff_id accepted_at rejected_by_staff_id rejected_at rejection_reason rejection_source submission_idempotency_key submission_payload_hash',
        'hospitals' => 'id public_id display_name address contact_phone contact_email latitude longitude active',
        'blood_units' => 'id donation_id bag_reference volume_ml collection_status collection_fail_reason started_by_staff_id started_at completed_by_staff_id completed_at quarantined_at separation_outcome separation_failure_reason separated_by_staff_id separated_at',
        'request_allocations' => 'id request_id blood_component_id allocated_at',
        'component_disposals' => 'id blood_component_id disposed_by_staff_id reason disposed_at',
        'blood_components' => 'id component_reference donation_id blood_unit_id component_type volume_ml abo_group rh_factor expires_at expiry_rule_code processing_decision processed_at status created_at released_at',
        'donor_profiles' => 'id donor_reference full_name date_of_birth national_id phone address created_at',
        'staff_accounts' => 'id name email password_hash active created_at',
        'roles' => 'id code display_name scope',
        'staff_assignments' => 'id staff_account_id role_id scope blood_bank_id hospital_id assigned_by_staff_id assigned_at removed_by_staff_id removed_at',
        'donations' => 'id donation_reference donor_profile_id blood_bank_id registered_by_staff_id status registered_at',
        'blood_banks' => 'id public_id display_name address contact_phone contact_email latitude longitude active',
        'lab_test_results' => 'id donation_id results status requires_follow_up follow_up_reason abo_group rh_factor failure_reason recorded_by_staff_id recorded_at finalized_by_staff_id finalized_at completed_at',
        'assessment_results' => 'id donation_id answers weight_kg hemoglobin_g_dl systolic_bp_mmhg diastolic_bp_mmhg pulse_bpm temperature_c final_decision deferral_type deferral_reason deferral_until assessed_by_staff_id assessed_at',
        'forecast_runs' => 'id blood_bank_id requested_by_staff_id status idempotency_key input_fingerprint requested_at started_at completed_at as_of timezone history_start history_end data_complete_through forecast_start horizon_days target_definition_version dataset_version feature_version attribution_version model_version model_artifact_reference model_checksum snapshot_reference snapshot_checksum evaluation_report_reference parameters result_manifest coverage quality_flags error_code error_message',
        'demand_forecasts' => 'id forecast_run_id component_type abo_group rh_factor forecast_date predicted_units p10_units p50_units p90_units method result_status reason_code quality_flags generated_at',
        'donation_samples' => 'id donation_id blood_unit_id blood_bank_id sample_reference recorded_by_staff_id recorded_at',
        'lab_test_result_samples' => 'id lab_test_result_id donation_sample_id donation_id',
    ];

    private const NULLABLE = [
        'requests' => 'accepted_bank_id accepted_by_staff_id accepted_at rejected_by_staff_id rejected_at rejection_reason rejection_source submission_idempotency_key submission_payload_hash',
        'hospitals' => 'contact_phone contact_email latitude longitude',
        'blood_units' => 'bag_reference volume_ml collection_fail_reason completed_by_staff_id completed_at quarantined_at separation_outcome separation_failure_reason separated_by_staff_id separated_at',
        'request_allocations' => '',
        'component_disposals' => '',
        'blood_components' => 'abo_group rh_factor expiry_rule_code released_at',
        'donor_profiles' => 'national_id address',
        'staff_accounts' => '',
        'roles' => '',
        'staff_assignments' => 'blood_bank_id hospital_id removed_by_staff_id removed_at',
        'donations' => '',
        'blood_banks' => 'contact_phone contact_email latitude longitude',
        'lab_test_results' => 'follow_up_reason abo_group rh_factor failure_reason recorded_at finalized_by_staff_id finalized_at completed_at',
        'assessment_results' => 'deferral_type deferral_reason deferral_until',
        'forecast_runs' => 'started_at completed_at history_start data_complete_through dataset_version snapshot_reference snapshot_checksum evaluation_report_reference error_code error_message',
        'demand_forecasts' => 'p10_units p50_units p90_units reason_code',
        'donation_samples' => '',
        'lab_test_result_samples' => '',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('blood_bank_foundation_test', DB::connection()->getDatabaseName(), 'Destructive schema checks require the dedicated test schema.');
        Artisan::call('migrate:fresh', ['--force' => true]);
        Artisan::call('db:seed', ['--force' => true]);
    }

    private function row(string $table): array
    {
        $row = DB::table($table)->orderBy('id')->first();
        $this->assertNotNull($row, "Synthetic fixture missing: $table");

        return (array) $row;
    }

    private function rejects(callable $operation): void
    {
        try {
            $operation();
        } catch (QueryException $error) {
            $this->assertContains((string) $error->getCode(), ['23000', 'HY000']);

            return;
        }
        $this->fail('Database accepted a source-invalid record.');
    }

    private function duplicate(string $table, array $changes = []): array
    {
        $row = $this->row($table);
        unset($row['id']);

        return array_replace($row, $changes);
    }

    public function test_current_domain_table_inventory_excludes_legacy_entities(): void
    {
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
            foreach (explode(' ', self::FIELDS[$table]) as $column) {
                $this->assertTrue(Schema::hasColumn($table, $column), $table.'.'.$column);
            }
        }
        foreach (['patients', 'hospital_requests', 'inventory_units', 'eligibility_decisions'] as $legacy) {
            $this->assertFalse(Schema::hasTable($legacy), $legacy);
        }
    }

    public function test_schema_rolls_back_and_reapplies_from_empty_mysql(): void
    {
        $this->assertSame(0, Artisan::call('migrate:reset', ['--force' => true]));
        foreach (self::TABLES as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertSame(0, Artisan::call('db:seed', ['--force' => true]));
        $this->assertGreaterThanOrEqual(2, DB::table('blood_banks')->count());
        $this->assertGreaterThanOrEqual(2, DB::table('hospitals')->count());
    }

    public function test_all_source_columns_preserve_declared_nullability_and_json(): void
    {
        foreach (self::FIELDS as $table => $fields) {
            $metadata = DB::select('SELECT COLUMN_NAME, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [DB::connection()->getDatabaseName(), $table]);
            $actual = [];
            foreach ($metadata as $column) {
                $actual[$column->COLUMN_NAME] = $column->IS_NULLABLE;
            }
            $nullable = explode(' ', self::NULLABLE[$table]);
            foreach (explode(' ', $fields) as $field) {
                $this->assertSame(in_array($field, $nullable, true) ? 'YES' : 'NO', $actual[$field], $table.'.'.$field);
            }
        }
        $sample = ['synthetic' => true, 'answers' => ['alpha', null, 12]];
        $assessment = $this->row('assessment_results');
        DB::table('assessment_results')->where('id', $assessment['id'])->update(['answers' => json_encode($sample, JSON_THROW_ON_ERROR)]);
        $stored = DB::table('assessment_results')->where('id', $assessment['id'])->value('answers');
        $this->assertEquals($sample, json_decode($stored, true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_seed_is_idempotent_in_counts_and_relationship_graph(): void
    {
        $before = [];
        foreach (self::TABLES as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        Artisan::call('db:seed', ['--force' => true]);
        foreach ($before as $table => $rows) {
            $this->assertSame($rows, DB::table($table)->orderBy('id')->get()->toJson(), $table);
        }
    }

    public function test_foreign_keys_reject_orphans_and_preserve_clinical_history(): void
    {
        $donation = $this->row('donations');
        $this->rejects(fn () => DB::table('donations')->where('id', $donation['id'])->update(['donor_profile_id' => 99999999]));
        $this->rejects(fn () => DB::table('donor_profiles')->where('id', $donation['donor_profile_id'])->delete());
        $this->assertDatabaseHas('donations', ['id' => $donation['id'], 'donor_profile_id' => $donation['donor_profile_id']]);
    }

    public function test_declared_unique_business_references_reject_duplicates(): void
    {
        foreach (['staff_accounts', 'roles', 'blood_banks', 'hospitals', 'donor_profiles', 'donations', 'blood_components', 'requests'] as $table) {
            $this->rejects(fn () => DB::table($table)->insert($this->duplicate($table)));
        }
    }

    public function test_assignment_scope_cannot_mismatch_role_or_organization(): void
    {
        $bank = DB::table('blood_banks')->value('id');
        $role = DB::table('roles')->where('scope', 'hospital')->value('id');
        $this->assertNotNull($role);
        $assignment = $this->duplicate('staff_assignments', ['role_id' => $role, 'scope' => 'bank', 'blood_bank_id' => $bank, 'hospital_id' => null]);
        $this->rejects(fn () => DB::table('staff_assignments')->insert($assignment));
        $assignment['scope'] = 'hospital';
        $this->rejects(fn () => DB::table('staff_assignments')->insert($assignment));
    }

    public function test_removal_retains_account_and_assignment_history(): void
    {
        $row = $this->row('staff_assignments');
        DB::table('staff_assignments')->where('id', $row['id'])->update(['removed_at' => '2026-01-01 12:00:00', 'removed_by_staff_id' => $row['assigned_by_staff_id']]);
        $this->assertDatabaseHas('staff_accounts', ['id' => $row['staff_account_id']]);
        $this->assertDatabaseHas('staff_assignments', ['id' => $row['id'], 'role_id' => $row['role_id']]);
    }

    public function test_one_to_one_donation_records_and_component_trace_agree(): void
    {
        foreach (['assessment_results', 'blood_units', 'lab_test_results'] as $table) {
            $this->rejects(fn () => DB::table($table)->insert($this->duplicate($table)));
        }
        $component = $this->row('blood_components');
        $different = DB::table('donations')->where('id', '!=', $component['donation_id'])->value('id');
        $this->assertNotNull($different);
        $this->rejects(fn () => DB::table('blood_components')->where('id', $component['id'])->update(['donation_id' => $different]));
    }

    public function test_assessment_deferral_fields_follow_existing_invariant(): void
    {
        $id = DB::table('assessment_results')->value('id');
        $this->rejects(fn () => DB::table('assessment_results')->where('id', $id)->update(['final_decision' => 'Deferred', 'deferral_type' => 'temporary', 'deferral_reason' => null, 'deferral_until' => null]));
        $this->rejects(fn () => DB::table('assessment_results')->where('id', $id)->update(['final_decision' => 'Eligible', 'deferral_reason' => 'invalid retained reason']));
    }

    public function test_deferred_assessment_cannot_omit_its_deferral_type(): void
    {
        $id = DB::table('assessment_results')->value('id');
        $this->rejects(fn () => DB::table('assessment_results')->where('id', $id)->update([
            'final_decision' => 'Deferred', 'deferral_type' => null,
            'deferral_reason' => 'Synthetic deferred reason', 'deferral_until' => null,
        ]));
    }

    public function test_rejected_request_cannot_omit_rejection_source(): void
    {
        $id = DB::table('requests')->value('id');
        $this->rejects(fn () => DB::table('requests')->where('id', $id)->update([
            'status' => 'Rejected', 'accepted_bank_id' => null, 'accepted_by_staff_id' => null,
            'accepted_at' => null, 'rejected_by_staff_id' => null,
            'rejected_at' => '2026-01-01 12:00:00', 'rejection_reason' => 'Synthetic rejection',
            'rejection_source' => null,
        ]));
    }

    public function test_specific_component_can_be_allocated_only_once(): void
    {
        $allocation = $this->row('request_allocations');
        $this->rejects(fn () => DB::table('request_allocations')->insert($this->duplicate('request_allocations')));
        $this->assertSame(1, DB::table('request_allocations')->where('blood_component_id', $allocation['blood_component_id'])->count());
    }

    public function test_disposal_once_only_preserves_link_and_original_actor(): void
    {
        $disposal = $this->row('component_disposals');
        $this->rejects(fn () => DB::table('component_disposals')->insert($this->duplicate('component_disposals')));
        $this->assertDatabaseHas('component_disposals', $disposal);
        $component = DB::table('blood_components')->find($disposal['blood_component_id']);
        $this->assertDatabaseHas('donations', ['id' => $component->donation_id]);
    }

    public function test_two_independent_mysql_connections_compete_for_one_component(): void
    {
        $allocation = $this->row('request_allocations');
        $request = DB::table('requests')->find($allocation['request_id']);
        $component = DB::table('blood_components as c')
            ->join('donations as d', 'd.id', '=', 'c.donation_id')
            ->where('d.blood_bank_id', $request->accepted_bank_id)
            ->whereNotIn('c.id', DB::table('request_allocations')->select('blood_component_id'))
            ->whereNotIn('c.id', DB::table('component_disposals')->select('blood_component_id'))
            ->value('c.id');
        $this->assertNotNull($component, 'Race fixture requires an unallocated component at accepted bank.');
        $config = config('database.connections.mysql');
        $barrier = sys_get_temp_dir().'/bb-schema-race-'.bin2hex(random_bytes(8));
        $payload = json_encode([
            'dsn' => 'mysql:host='.$config['host'].';port='.$config['port'].';dbname='.$config['database'],
            'user' => $config['username'], 'password' => $config['password'],
            'request' => $allocation['request_id'], 'component' => $component, 'barrier' => $barrier,
        ], JSON_THROW_ON_ERROR);
        $code = <<<'PHP'
$p=json_decode(stream_get_contents(STDIN),true);
$db=new PDO($p['dsn'],$p['user'],$p['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$deadline=microtime(true)+10;
while(!file_exists($p['barrier']) && microtime(true)<$deadline){usleep(1000);clearstatcache();}
if(!file_exists($p['barrier'])){echo 'barrier-timeout';exit(2);}
try{$stmt=$db->prepare('INSERT INTO request_allocations (request_id,blood_component_id,allocated_at) VALUES (?,?,?)');$stmt->execute([$p['request'],$p['component'],'2026-01-01 12:00:00']);echo 'inserted';}
catch(PDOException $e){echo $e->getCode()==='23000'?'duplicate':'unexpected-error';}
PHP;
        $children = [];
        try {
            for ($i = 0; $i < 2; $i++) {
                $process = proc_open([PHP_BINARY, '-r', $code], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
                $this->assertIsResource($process);
                fwrite($pipes[0], $payload);
                fclose($pipes[0]);
                $children[] = [$process, $pipes];
            }
            touch($barrier);
            $outcomes = [];
            foreach ($children as [$process, $pipes]) {
                $outcomes[] = stream_get_contents($pipes[1]);
                fclose($pipes[1]);
                $stderr = stream_get_contents($pipes[2]);
                fclose($pipes[2]);
                $this->assertSame('', $stderr, 'Child connection emitted unexpected error; private configuration omitted.');
                $this->assertSame(0, proc_close($process));
            }
            sort($outcomes);
            $this->assertSame(['duplicate', 'inserted'], $outcomes);
            $this->assertSame(1, DB::table('request_allocations')->where('blood_component_id', $component)->count());
        } finally {
            if (file_exists($barrier)) {
                unlink($barrier);
            }
        }
    }

    public function test_accepted_bank_must_equal_immutable_addressed_destination(): void
    {
        $row = $this->row('requests');
        $other = DB::table('blood_banks')->where('id', '!=', $row['addressed_bank_id'])->value('id');
        $this->assertNotNull($other);
        $this->rejects(fn () => DB::table('requests')->where('id', $row['id'])->update(['accepted_bank_id' => $other]));
    }

    public function test_synthetic_stock_contains_unavailable_and_competing_request_fixtures(): void
    {
        $this->assertGreaterThanOrEqual(2, DB::table('requests')->where('status', 'Pending')->count());
        foreach (['Available', 'Awaiting_tests', 'allocated', 'disposed'] as $status) {
            $this->assertGreaterThan(0, DB::table('blood_components')->where('status', $status)->count(), $status);
        }
    }

    public function test_forecast_idempotency_and_series_date_keys_are_unique(): void
    {
        $this->rejects(fn () => DB::table('forecast_runs')->insert($this->duplicate('forecast_runs')));
        $this->rejects(fn () => DB::table('demand_forecasts')->insert($this->duplicate('demand_forecasts')));
    }

    public function test_negative_or_partial_unordered_forecast_quantiles_are_rejected(): void
    {
        $id = DB::table('demand_forecasts')->value('id');
        $this->rejects(fn () => DB::table('demand_forecasts')->where('id', $id)->update(['predicted_units' => -1]));
        $this->rejects(fn () => DB::table('demand_forecasts')->where('id', $id)->update(['p10_units' => 5, 'p50_units' => 2, 'p90_units' => 9]));
        $this->rejects(fn () => DB::table('demand_forecasts')->where('id', $id)->update(['p10_units' => 1, 'p50_units' => null, 'p90_units' => null]));
    }

    public function test_forced_multi_row_failure_rolls_back_prior_write(): void
    {
        $row = $this->row('donor_profiles');
        try {
            DB::transaction(function () use ($row) {
                DB::table('donor_profiles')->where('id', $row['id'])->update(['full_name' => 'Synthetic transaction marker']);
                throw new \RuntimeException('Synthetic forced failure');
            });
        } catch (\RuntimeException $error) {
            $this->assertSame('Synthetic forced failure', $error->getMessage());
        }
        $this->assertDatabaseHas('donor_profiles', ['id' => $row['id'], 'full_name' => $row['full_name']]);
    }

    public function test_seeded_passwords_are_hashes_not_login_authority(): void
    {
        $row = $this->row('staff_accounts');
        $this->assertNotSame('unknown', Hash::info($row['password_hash'])['algoName']);
        $this->assertFalse(Hash::check('synthetic-fixture-not-operational', $row['password_hash']));
        $this->assertFalse((bool) $row['active']);
        $this->assertFalse(Schema::hasColumn('staff_accounts', 'password'));
        $this->getJson('/api/v1/session')->assertUnauthorized();
    }

    public function test_foundation_real_database_health_survives_domain_schema(): void
    {
        $this->getJson('/api/v1/health')->assertOk()->assertJsonPath('data.database', 'ok');
        $this->getJson('/api/v1/session')->assertUnauthorized();
    }
}
