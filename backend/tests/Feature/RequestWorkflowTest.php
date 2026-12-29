<?php

namespace Tests\Feature;

use Database\Seeders\SyntheticDomainSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class RequestWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'Request-test-only-!741';

    private int $bankA;

    private int $bankB;

    private int $hospitalA;

    private int $hospitalB;

    private array $hospitalStaff;

    private array $otherHospitalStaff;

    private array $inventoryStaff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('blood_bank_foundation_test', DB::connection()->getDatabaseName());
        $this->seed(SyntheticDomainSeeder::class);
        $this->bankA = $this->organization('blood_banks', 'Request bank A', 'REQ-BANK-A', 33.5, 36.3);
        $this->bankB = $this->organization('blood_banks', 'Request bank B', 'REQ-BANK-B', 33.6, 36.4);
        $this->hospitalA = $this->organization('hospitals', 'Request hospital A', 'REQ-HOSP-A', 33.4, 36.2);
        $this->hospitalB = $this->organization('hospitals', 'Request hospital B', 'REQ-HOSP-B', 33.5, 36.3);
        $this->hospitalStaff = $this->account('hospital_staff', $this->hospitalA);
        $this->otherHospitalStaff = $this->account('hospital_staff', $this->hospitalB);
        $this->inventoryStaff = $this->account('inventory_staff', $this->bankA);
    }

    private function organization(string $table, string $name, string $publicId, float $latitude, float $longitude): int
    {
        return DB::table($table)->insertGetId(['public_id' => $publicId, 'display_name' => $name,
            'address' => 'Synthetic request test', 'latitude' => $latitude, 'longitude' => $longitude,
            'active' => true]);
    }

    private function account(string $role, int $organization): array
    {
        $staffId = DB::table('staff_accounts')->insertGetId(['name' => 'Request '.$role,
            'email' => 'request.'.bin2hex(random_bytes(7)).'@example.test', 'password_hash' => Hash::make(self::PASSWORD),
            'active' => true, 'created_at' => now()]);
        $scope = DB::table('roles')->where('code', $role)->value('scope');
        $assignmentId = DB::table('staff_assignments')->insertGetId(['staff_account_id' => $staffId,
            'role_id' => DB::table('roles')->where('code', $role)->value('id'), 'scope' => $scope,
            'blood_bank_id' => $scope === 'bank' ? $organization : null,
            'hospital_id' => $scope === 'hospital' ? $organization : null,
            'assigned_by_staff_id' => $staffId, 'assigned_at' => now()]);

        return ['id' => $staffId, 'assignment' => $assignmentId, 'email' => DB::table('staff_accounts')->where('id', $staffId)->value('email')];
    }

    private function signIn(array $account): void
    {
        $this->postJson('/api/v1/logout');
        $this->postJson('/api/v1/login', ['email' => $account['email'], 'password' => self::PASSWORD])->assertOk();
    }

    private function availableComponent(int $bank, array $changes = []): int
    {
        $staffId = $this->inventoryStaff['id'];
        $donor = DB::table('donor_profiles')->insertGetId(['donor_reference' => 'REQ-D-'.bin2hex(random_bytes(6)),
            'full_name' => 'Synthetic request donor', 'date_of_birth' => '1990-02-03', 'national_id' => null,
            'phone' => '+963111111111', 'address' => null, 'created_at' => now()]);
        $donation = DB::table('donations')->insertGetId(['donation_reference' => 'REQ-A-'.bin2hex(random_bytes(6)),
            'donor_profile_id' => $donor, 'blood_bank_id' => $bank, 'registered_by_staff_id' => $staffId,
            'status' => 'Released', 'registered_at' => now()]);
        $unit = DB::table('blood_units')->insertGetId(['donation_id' => $donation,
            'bag_reference' => 'REQ-BAG-'.bin2hex(random_bytes(5)), 'volume_ml' => 450,
            'collection_status' => 'Successful', 'started_by_staff_id' => $staffId, 'started_at' => now(),
            'completed_by_staff_id' => $staffId, 'completed_at' => now(), 'quarantined_at' => now(),
            'separation_outcome' => 'Successful', 'separated_by_staff_id' => $staffId, 'separated_at' => now()]);
        DB::table('lab_test_results')->insert(['donation_id' => $donation, 'results' => json_encode(['synthetic' => 'negative']),
            'status' => 'Passed', 'requires_follow_up' => false, 'abo_group' => 'O', 'rh_factor' => '+',
            'recorded_by_staff_id' => $staffId, 'recorded_at' => now(), 'finalized_by_staff_id' => $staffId,
            'finalized_at' => now(), 'completed_at' => now()]);
        $data = array_replace(['component_reference' => 'REQ-C-'.bin2hex(random_bytes(6)),
            'component_type' => 'packed_red_cells', 'volume_ml' => 300, 'abo_group' => 'O', 'rh_factor' => '+',
            'expires_at' => now()->addDays(30), 'expiry_rule_code' => 'test-profile', 'processing_decision' => 'accepted',
            'processed_at' => now(), 'status' => 'Available', 'created_at' => now(), 'released_at' => now()], $changes);

        return DB::table('blood_components')->insertGetId(array_merge($data, ['donation_id' => $donation, 'blood_unit_id' => $unit]));
    }

    private function criteria(array $changes = []): array
    {
        return array_replace(['component_type' => 'packed_red_cells', 'abo_group' => 'O', 'rh_factor' => '+', 'quantity_units' => 1], $changes);
    }

    private function submission(string $bankPublicId, array $changes = []): array
    {
        return array_replace($this->criteria(), ['patient_reference' => 'PAT-LOCAL-001',
            'needed_by_at' => now()->addDay()->utc()->toISOString(), 'urgency' => 'urgent',
            'delivery_location' => 'Synthetic ward', 'requester_contact' => 'Ward desk',
            'addressed_bank_public_id' => $bankPublicId], $changes);
    }

    private function match(): array
    {
        return $this->postJson('/api/v1/request-matches', $this->criteria())->assertOk()->json('data.match');
    }

    public function test_tc038_match_selects_nearest_full_exact_bank_without_writes_or_reservation(): void
    {
        $bankAUnit = $this->availableComponent($this->bankA);
        $bankBUnitOne = $this->availableComponent($this->bankB);
        $bankBUnitTwo = $this->availableComponent($this->bankB);
        $this->signIn($this->hospitalStaff);
        $response = $this->postJson('/api/v1/request-matches', $this->criteria(['quantity_units' => 2]))
            ->assertOk()->assertJsonPath('data.state', 'matched')
            ->assertJsonPath('data.match.blood_bank.public_id', 'REQ-BANK-B');
        $this->assertNotNull($response->json('data.match.distance_km'));
        $this->assertDatabaseMissing('requests', ['patient_reference' => 'PAT-LOCAL-001']);
        $this->assertSame(0, DB::table('request_allocations')->whereIn('blood_component_id', [$bankAUnit, $bankBUnitOne, $bankBUnitTwo])->count());
    }

    public function test_no_match_does_not_pool_stock_and_missing_hospital_location_is_indeterminate(): void
    {
        $this->availableComponent($this->bankA);
        $this->availableComponent($this->bankB);
        $this->signIn($this->hospitalStaff);
        $this->postJson('/api/v1/request-matches', $this->criteria(['quantity_units' => 2]))
            ->assertOk()->assertJsonPath('data.state', 'no_match');
        DB::table('hospitals')->where('id', $this->hospitalA)->update(['latitude' => null]);
        $this->postJson('/api/v1/request-matches', $this->criteria())
            ->assertOk()->assertJsonPath('data.state', 'indeterminate');
        $this->assertSame(0, DB::table('requests')->where('hospital_id', $this->hospitalA)->count());
    }

    public function test_search_excludes_unlocated_banks_with_warning(): void
    {
        $this->availableComponent($this->bankA);
        $this->availableComponent($this->bankB);
        DB::table('blood_banks')->where('id', $this->bankB)->update(['latitude' => null]);
        $this->signIn($this->hospitalStaff);
        $this->postJson('/api/v1/request-matches', $this->criteria())->assertOk()
            ->assertJsonPath('data.match.blood_bank.public_id', 'REQ-BANK-A')
            ->assertJsonPath('data.warnings.0', 'Some otherwise qualifying banks could not be ranked because their location is missing.');
    }

    public function test_equal_distance_banks_are_tied_by_public_id(): void
    {
        $this->availableComponent($this->bankA);
        $this->availableComponent($this->bankB);
        DB::table('blood_banks')->where('id', $this->bankB)->update(['latitude' => 33.5, 'longitude' => 36.3]);
        $this->signIn($this->hospitalStaff);
        $this->postJson('/api/v1/request-matches', $this->criteria())->assertOk()
            ->assertJsonPath('data.match.blood_bank.public_id', 'REQ-BANK-A');
    }

    public function test_submission_revalidates_scope_and_supports_idempotent_retry_without_reservation(): void
    {
        $component = $this->availableComponent($this->bankA);
        $this->signIn($this->hospitalStaff);
        $body = $this->submission('REQ-BANK-A');
        $first = $this->postJson('/api/v1/requests', $body, ['Idempotency-Key' => 'retry-001'])->assertCreated()
            ->assertJsonPath('data.request.status', 'Pending')->assertJsonPath('data.request.patient_reference', 'PAT-LOCAL-001');
        $reference = $first->json('data.request.request_reference');
        $this->postJson('/api/v1/requests', $body, ['Idempotency-Key' => 'retry-001'])->assertOk()
            ->assertJsonPath('data.request.request_reference', $reference)->assertJsonPath('data.replayed', true);
        $this->postJson('/api/v1/requests', array_replace($body, ['quantity_units' => 2]), ['Idempotency-Key' => 'retry-001'])->assertConflict();
        $this->assertDatabaseHas('requests', ['request_reference' => $reference, 'addressed_bank_id' => $this->bankA,
            'hospital_id' => $this->hospitalA, 'quantity_units' => 1, 'status' => 'Pending']);
        $this->assertDatabaseMissing('request_allocations', ['blood_component_id' => $component]);
    }

    public function test_stale_match_cannot_be_submitted_and_cross_hospital_data_is_hidden(): void
    {
        $component = $this->availableComponent($this->bankA);
        $this->signIn($this->hospitalStaff);
        $body = $this->submission('REQ-BANK-A');
        DB::table('blood_components')->where('id', $component)->update(['status' => 'Allocated']);
        $this->postJson('/api/v1/requests', $body)->assertConflict();
        $this->assertSame(0, DB::table('requests')->where('hospital_id', $this->hospitalA)->count());
        $this->availableComponent($this->bankA);
        $created = $this->postJson('/api/v1/requests', $body)->assertCreated()->json('data.request.request_reference');
        $this->signIn($this->otherHospitalStaff);
        $this->getJson('/api/v1/requests')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/requests/')->assertOk()->assertJsonMissing(['patient_reference' => 'PAT-LOCAL-001']);
    }

    public function test_bank_deactivated_after_matching_requires_a_new_search(): void
    {
        $component = $this->availableComponent($this->bankA);
        $this->signIn($this->hospitalStaff);
        $this->postJson('/api/v1/request-matches', $this->criteria())->assertOk()
            ->assertJsonPath('data.match.blood_bank.public_id', 'REQ-BANK-A');

        DB::table('blood_banks')->where('id', $this->bankA)->update(['active' => false]);

        $this->postJson('/api/v1/requests', $this->submission('REQ-BANK-A'))->assertConflict();
        $this->assertDatabaseMissing('requests', ['hospital_id' => $this->hospitalA]);
        $this->assertDatabaseMissing('request_allocations', ['blood_component_id' => $component]);
    }

    public function test_authorized_bank_acceptance_allocates_all_or_none_and_rejects_insufficient_similar_request(): void
    {
        $firstComponent = $this->availableComponent($this->bankA);
        $secondComponent = $this->availableComponent($this->bankA);
        $this->signIn($this->hospitalStaff);
        $first = $this->postJson('/api/v1/requests', $this->submission('REQ-BANK-A', ['quantity_units' => 2]))->assertCreated()->json('data.request');
        $second = $this->postJson('/api/v1/requests', $this->submission('REQ-BANK-A', ['patient_reference' => 'PAT-LOCAL-002', 'quantity_units' => 2]))->assertCreated()->json('data.request');
        $this->signIn($this->inventoryStaff);
        $accepted = $this->postJson('/api/v1/requests/'.$first['id'].'/accept')
            ->assertOk()->assertJsonPath('data.request.status', 'Accepted')
            ->assertJsonPath('data.delivery_status', 'not_recorded');
        $this->assertEqualsCanonicalizing(
            DB::table('blood_components')->whereIn('id', [$firstComponent, $secondComponent])->pluck('component_reference')->all(),
            $accepted->json('data.allocated_component_references'),
        );
        $this->assertSame('Rejected', DB::table('requests')->where('id', $second['id'])->value('status'));
        $this->assertSame('automatic', DB::table('requests')->where('id', $second['id'])->value('rejection_source'));
        $this->assertSame(2, DB::table('request_allocations')->where('request_id', $first['id'])->count());
        $this->assertSame(2, DB::table('blood_components')->whereIn('id', [$firstComponent, $secondComponent])->where('status', 'Allocated')->count());
        $this->getJson('/api/v1/requests?status=Pending&per_page=1')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/requests?status=Accepted&per_page=1')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $first['id']);
        $this->getJson('/api/v1/requests?status=Rejected&per_page=1')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $second['id']);
        $this->postJson('/api/v1/requests/'.$first['id'].'/accept')->assertConflict();
    }

    public function test_failure_after_second_allocation_rolls_back_all_stock_and_request_changes(): void
    {
        $components = [$this->availableComponent($this->bankA), $this->availableComponent($this->bankA)];
        $this->signIn($this->hospitalStaff);
        $request = $this->postJson('/api/v1/requests', $this->submission('REQ-BANK-A', ['quantity_units' => 2]))
            ->assertCreated()->json('data.request');
        $this->signIn($this->inventoryStaff);

        $writes = 0;
        DB::listen(function ($query) use (&$writes) {
            if (str_starts_with(strtolower($query->sql), 'insert into `request_allocations`') && ++$writes === 2) {
                throw new \RuntimeException('Synthetic allocation write failure.');
            }
        });

        $url = '/api/v1/requests/'.$request['id'].'/accept';
        $this->postJson($url)->assertInternalServerError()->assertDontSee('Synthetic allocation write failure');
        $this->assertSame(2, $writes);
        $this->assertDatabaseHas('requests', ['id' => $request['id'], 'status' => 'Pending']);
        $this->assertDatabaseMissing('request_allocations', ['request_id' => $request['id']]);
        foreach ($components as $id) {
            $this->assertDatabaseHas('blood_components', ['id' => $id, 'status' => 'Available']);
        }

        $this->postJson($url)->assertOk()->assertJsonPath('data.request.status', 'Accepted');
        $this->assertSame($components, DB::table('request_allocations')->where('request_id', $request['id'])
            ->orderBy('blood_component_id')->pluck('blood_component_id')->all());
    }

    public function test_component_inventory_filters_and_keeps_other_banks_out(): void
    {
        $available = $this->availableComponent($this->bankA);
        $expired = $this->availableComponent($this->bankA, ['expires_at' => now()->subDay()]);
        $this->availableComponent($this->bankB);
        $url = '/api/v1/inventory/components';
        $this->signIn($this->hospitalStaff);
        $this->getJson($url)->assertForbidden();
        $this->signIn($this->inventoryStaff);
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $expired)->assertJsonPath('data.0.allocatable', 0)
            ->assertJsonPath('data.1.id', $available)->assertJsonPath('data.1.allocatable', 1);
        $this->getJson($url.'?component_type=packed_red_cells&abo_group=O&rh_factor=%2B&availability=available')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $available);
        $this->getJson($url.'?availability=unavailable')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $expired);
        $this->getJson($url.'?abo_group=AB')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($url.'?reference=missing')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($url.'?availability=invalid')->assertUnprocessable();
    }

    public function test_expiry_notices_are_scoped_and_do_not_record_disposal(): void
    {
        $expired = $this->availableComponent($this->bankA, ['expires_at' => now()->subDay()]);
        $this->availableComponent($this->bankB, ['expires_at' => now()->subDay()]);
        $this->availableComponent($this->bankA);
        $url = '/api/v1/inventory/expiry-notices';
        $this->signIn($this->hospitalStaff);
        $this->getJson($url)->assertForbidden();

        $this->signIn($this->inventoryStaff);
        for ($read = 0; $read < 2; $read++) {
            $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $expired)
                ->assertJsonPath('data.0.blood_bank.public_id', 'REQ-BANK-A');
        }
        $this->assertDatabaseMissing('component_disposals', ['blood_component_id' => $expired]);
    }

    public function test_physical_disposal_records_signed_in_actor_once_and_preserves_donation_link(): void
    {
        $expired = $this->availableComponent($this->bankA, ['expires_at' => now()->subDay(), 'created_at' => now()->subDays(2)]);
        $foreign = $this->availableComponent($this->bankB, ['expires_at' => now()->subDay()]);
        $reserved = $this->availableComponent($this->bankA, ['expires_at' => now()->subDay(), 'status' => 'Allocated']);
        $rejected = $this->availableComponent($this->bankA, ['status' => 'Rejected']);
        $donationId = DB::table('blood_components')->where('id', $expired)->value('donation_id');
        $url = '/api/v1/inventory/components/'.$expired.'/disposal';
        $actualTime = now()->utc()->startOfSecond();
        $body = ['physical_disposal_confirmed' => true, 'disposed_at' => $actualTime->toISOString()];

        $this->signIn($this->hospitalStaff);
        $this->postJson($url, $body)->assertForbidden();
        $this->signIn($this->inventoryStaff);
        $this->postJson($url, ['physical_disposal_confirmed' => true])->assertUnprocessable();
        $this->postJson($url, ['disposed_at' => $body['disposed_at']])->assertUnprocessable();
        $this->postJson($url, array_replace($body, ['disposed_at' => now()->addHour()->toISOString()]))->assertUnprocessable();
        $this->postJson('/api/v1/inventory/components/'.$foreign.'/disposal', $body)->assertNotFound();
        $this->postJson('/api/v1/inventory/components/'.$reserved.'/disposal', $body)->assertConflict();
        $this->assertDatabaseMissing('component_disposals', ['blood_component_id' => $expired]);
        $this->getJson('/api/v1/inventory/expiry-notices?kind=rejected')->assertOk()->assertJsonPath('data.0.id', $rejected);
        $this->postJson('/api/v1/inventory/components/'.$rejected.'/disposal', $body)->assertCreated();

        $record = $this->postJson($url, $body + ['disposed_by_staff_id' => $this->otherHospitalStaff['id']])
            ->assertCreated()->assertJsonPath('data.disposed_by_staff_id', $this->inventoryStaff['id'])->json('data');
        $this->postJson($url, $body)->assertConflict();
        $this->assertSame(1, DB::table('component_disposals')->where('blood_component_id', $expired)->count());
        $this->assertDatabaseHas('component_disposals', ['id' => $record['id'], 'blood_component_id' => $expired,
            'disposed_by_staff_id' => $this->inventoryStaff['id'], 'disposed_at' => $actualTime->format('Y-m-d H:i:s')]);
        $this->assertDatabaseHas('blood_components', ['id' => $expired, 'donation_id' => $donationId, 'status' => 'Disposed']);
        $this->getJson('/api/v1/inventory/expiry-notices')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_expiry_of_reserved_unit_is_visible_only_in_own_hospital_request(): void
    {
        $component = $this->availableComponent($this->bankA);
        $this->signIn($this->hospitalStaff);
        $request = $this->postJson('/api/v1/requests', $this->submission('REQ-BANK-A'))->assertCreated()->json('data.request');
        $this->signIn($this->inventoryStaff);
        $this->postJson('/api/v1/requests/'.$request['id'].'/accept')->assertOk();
        DB::table('blood_components')->where('id', $component)->update(['expires_at' => now()->subSecond()]);
        $this->getJson('/api/v1/inventory/expiry-notices')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/requests')->assertOk()->assertJsonMissingPath('data.0.reserved_components');
        $this->assertDatabaseHas('blood_components', ['id' => $component, 'status' => 'Allocated']);
        $this->assertDatabaseHas('request_allocations', ['blood_component_id' => $component, 'request_id' => $request['id']]);

        $this->signIn($this->hospitalStaff);
        $this->getJson('/api/v1/requests')->assertOk()->assertJsonPath('data.0.status', 'Accepted')
            ->assertJsonPath('data.0.reserved_components.0.component_reference',
                DB::table('blood_components')->where('id', $component)->value('component_reference'))
            ->assertJsonStructure(['data' => [['reserved_components' => [['expires_at']]]]]);
        $this->signIn($this->otherHospitalStaff);
        $this->getJson('/api/v1/requests')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_stock_expiring_at_allocation_time_is_rejected_without_partial_allocation(): void
    {
        $first = $this->availableComponent($this->bankA);
        $second = $this->availableComponent($this->bankA);
        $this->signIn($this->hospitalStaff);
        $request = $this->postJson('/api/v1/requests', $this->submission('REQ-BANK-A', ['quantity_units' => 2]))
            ->assertCreated()->json('data.request');
        DB::statement('UPDATE blood_components SET expires_at = UTC_TIMESTAMP(6) WHERE id = ?', [$second]);
        $this->signIn($this->inventoryStaff);
        DB::listen(function ($query) {
            if ($query->sql === 'SELECT UTC_TIMESTAMP(6) AS cutoff') {
                throw new \RuntimeException('Synthetic notice worklist failure.');
            }
        });
        $this->getJson('/api/v1/inventory/expiry-notices')->assertInternalServerError()
            ->assertDontSee('Synthetic notice worklist failure');
        $this->assertDatabaseMissing('component_disposals', ['blood_component_id' => $second]);
        $result = $this->postJson('/api/v1/requests/'.$request['id'].'/accept')
            ->assertOk()->assertJsonPath('data.request.status', 'Rejected')
            ->assertJsonPath('data.request.rejection_source', 'automatic');
        $this->assertSame([], $result->json('data.allocated_component_references'));
        $this->assertDatabaseMissing('request_allocations', ['blood_component_id' => $first]);
        $this->assertDatabaseMissing('request_allocations', ['blood_component_id' => $second]);
    }

    public function test_adequately_supplied_similar_request_stays_pending_and_manual_rejection_is_audited(): void
    {
        $this->availableComponent($this->bankA);
        $this->availableComponent($this->bankA);
        $this->availableComponent($this->bankA);
        $this->availableComponent($this->bankA);
        $this->signIn($this->hospitalStaff);
        $first = $this->postJson('/api/v1/requests', $this->submission('REQ-BANK-A', ['quantity_units' => 2]))->assertCreated()->json('data.request');
        $second = $this->postJson('/api/v1/requests', $this->submission('REQ-BANK-A', ['patient_reference' => 'PAT-LOCAL-002', 'quantity_units' => 2]))->assertCreated()->json('data.request');
        $third = $this->postJson('/api/v1/requests', $this->submission('REQ-BANK-A', ['patient_reference' => 'PAT-LOCAL-003']))->assertCreated()->json('data.request');
        $this->signIn($this->inventoryStaff);
        $this->postJson('/api/v1/requests/'.$first['id'].'/accept')->assertOk();
        $this->assertSame('Pending', DB::table('requests')->where('id', $second['id'])->value('status'));
        $this->postJson('/api/v1/requests/'.$third['id'].'/reject', ['reason' => 'No longer required'])->assertOk()
            ->assertJsonPath('data.request.rejection_source', 'manual');
        $this->assertDatabaseHas('requests', ['id' => $third['id'], 'rejected_by_staff_id' => $this->inventoryStaff['id'],
            'rejection_reason' => 'No longer required']);
        $this->assertSame(2, DB::table('request_allocations')->where('request_id', $first['id'])->count());
    }

    public function test_inventory_scope_and_exact_component_blood_group_and_expiry_are_enforced(): void
    {
        $this->availableComponent($this->bankA, ['abo_group' => 'A']);
        $this->availableComponent($this->bankA, ['component_type' => 'platelets']);
        $expired = $this->availableComponent($this->bankA);
        DB::statement('UPDATE blood_components SET expires_at = UTC_TIMESTAMP(6) WHERE id = ?', [$expired]);
        $this->signIn($this->hospitalStaff);
        $this->postJson('/api/v1/request-matches', $this->criteria())->assertOk()->assertJsonPath('data.state', 'no_match');
        $this->signIn($this->inventoryStaff);
        $this->getJson('/api/v1/requests')->assertOk();
        $foreign = DB::table('requests')->where('addressed_bank_id', '!=', $this->bankA)->value('id');
        if ($foreign) {
            $this->postJson('/api/v1/requests/'.$foreign.'/accept')->assertNotFound();
        }
    }

    public function test_request_endpoints_deny_unauthorized_and_revoked_hospital_assignments(): void
    {
        $this->postJson('/api/v1/request-matches', $this->criteria())->assertUnauthorized();
        $this->signIn($this->otherHospitalStaff);
        DB::table('staff_assignments')->where('id', $this->otherHospitalStaff['assignment'])->update(['removed_by_staff_id' => $this->otherHospitalStaff['id'], 'removed_at' => now()]);
        $this->postJson('/api/v1/request-matches', $this->criteria())->assertForbidden();
        $this->postJson('/api/v1/requests/1/accept')->assertForbidden();
    }

    public function test_bank_administrator_sees_and_decides_only_own_bank_requests(): void
    {
        $this->availableComponent($this->bankA);
        $this->availableComponent($this->bankB);
        $this->signIn($this->hospitalStaff);
        $own = $this->postJson('/api/v1/requests', $this->submission('REQ-BANK-A'))->assertCreated()->json('data.request');
        $otherHospital = $this->otherHospitalStaff;
        DB::table('hospitals')->where('id', $this->hospitalB)->update(['latitude' => 33.6, 'longitude' => 36.4]);
        $this->signIn($otherHospital);
        $other = $this->postJson('/api/v1/requests', $this->submission('REQ-BANK-B', ['patient_reference' => 'LOCAL-PAT-B']))
            ->assertCreated()->json('data.request');
        $administrator = $this->account('bank_administrator', $this->bankA);
        $this->signIn($administrator);
        $this->getJson('/api/v1/requests')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.hospital_name', 'Request hospital A')
            ->assertJsonPath('data.0.patient_reference', 'PAT-LOCAL-001');
        $this->postJson('/api/v1/requests/'.$own['id'].'/accept')->assertOk();
        $this->postJson('/api/v1/requests/'.$other['id'].'/accept')->assertNotFound();
    }

    public function test_tc042_two_processes_cannot_accept_the_same_request_twice(): void
    {
        $components = [$this->availableComponent($this->bankA), $this->availableComponent($this->bankA)];
        $secondInventoryStaff = $this->account('inventory_staff', $this->bankA);
        $this->signIn($this->hospitalStaff);
        $request = $this->postJson('/api/v1/requests', $this->submission('REQ-BANK-A', ['quantity_units' => 2]))->assertCreated()->json('data.request');
        $outcomes = $this->raceAcceptances([$request['id'], $request['id']], [$this->inventoryStaff, $secondInventoryStaff], $this->bankA);
        $this->assertSame(1, count(array_filter($outcomes, fn (array $outcome) => $outcome['status'] === 'Accepted')));
        $this->assertSame(1, count(array_filter($outcomes, fn (array $outcome) => $outcome['status'] === 'conflict')));
        $this->assertDatabaseHas('requests', ['id' => $request['id'], 'status' => 'Accepted']);
        $this->assertSame($components, DB::table('request_allocations')->where('request_id', $request['id'])
            ->orderBy('blood_component_id')->pluck('blood_component_id')->all());
        $this->cleanRaceFixture([$request['id']], $components,
            [$this->hospitalStaff['id'], $this->otherHospitalStaff['id'], $this->inventoryStaff['id'], $secondInventoryStaff['id']],
            [$this->bankA, $this->bankB], [$this->hospitalA, $this->hospitalB]);
        DB::commit();
        DB::beginTransaction();
    }

    public function test_two_distinct_concurrent_requests_cannot_allocate_the_same_component(): void
    {
        $component = $this->availableComponent($this->bankA);
        $secondInventoryStaff = $this->account('inventory_staff', $this->bankA);
        $this->signIn($this->hospitalStaff);
        $first = $this->postJson('/api/v1/requests', $this->submission('REQ-BANK-A', ['patient_reference' => 'RACE-PAT-1']))
            ->assertCreated()->json('data.request');
        $second = $this->postJson('/api/v1/requests', $this->submission('REQ-BANK-A', ['patient_reference' => 'RACE-PAT-2']))
            ->assertCreated()->json('data.request');

        $outcomes = $this->raceAcceptances([$first['id'], $second['id']], [$this->inventoryStaff, $secondInventoryStaff], $this->bankA);
        $this->assertSame(1, count(array_filter($outcomes, fn (array $outcome) => $outcome['status'] === 'Accepted')));
        $this->assertSame(1, DB::table('request_allocations')->where('blood_component_id', $component)->count());
        $statuses = DB::table('requests')->whereIn('id', [$first['id'], $second['id']])->orderBy('id')->pluck('status')->all();
        $this->assertSame(1, count(array_filter($statuses, fn (string $status) => $status === 'Accepted')));
        $this->assertSame(1, count(array_filter($statuses, fn (string $status) => $status === 'Rejected')));
        $acceptedId = DB::table('requests')->whereIn('id', [$first['id'], $second['id']])->where('status', 'Accepted')->value('id');
        $rejectedId = $acceptedId === $first['id'] ? $second['id'] : $first['id'];
        $this->assertDatabaseHas('requests', ['id' => $acceptedId, 'status' => 'Accepted']);
        $this->assertDatabaseHas('requests', ['id' => $rejectedId, 'status' => 'Rejected', 'rejection_source' => 'automatic']);
        $this->cleanRaceFixture([$first['id'], $second['id']], [$component],
            [$this->hospitalStaff['id'], $this->otherHospitalStaff['id'], $this->inventoryStaff['id'], $secondInventoryStaff['id']],
            [$this->bankA, $this->bankB], [$this->hospitalA, $this->hospitalB]);
        DB::commit();
        DB::beginTransaction();
    }

    private function raceAcceptances(array $requestIds, array $accounts, int $bankId): array
    {
        // Commit only the race fixtures so independent PHP processes see the same MySQL rows.
        DB::commit();
        DB::beginTransaction();
        DB::table('blood_banks')->where('id', $bankId)->lockForUpdate()->first();
        $directory = sys_get_temp_dir().'/request-accept-race-'.bin2hex(random_bytes(6));
        mkdir($directory, 0700, true);
        $gate = $directory.'/go';
        $processes = [];
        foreach ($accounts as $index => $account) {
            $ready = $directory.'/ready-'.$index;
            $processes[] = new Process([PHP_BINARY, __DIR__.'/../Support/request-accept-worker.php',
                (string) $requestIds[$index], (string) $account['id'], (string) $account['assignment'], $ready, $gate], dirname(__DIR__, 2),
                ['APP_ENV' => 'testing', 'DB_DATABASE' => 'blood_bank_foundation_test']);
        }
        try {
            foreach ($processes as $process) {
                $process->start();
            }
            $deadline = microtime(true) + 10;
            while ((! file_exists($directory.'/ready-0') || ! file_exists($directory.'/ready-1')) && microtime(true) < $deadline) {
                usleep(10000);
            }
            $this->assertFileExists($directory.'/ready-0');
            $this->assertFileExists($directory.'/ready-1');
            touch($gate);
            $deadline = microtime(true) + 10;
            while ((! file_exists($directory.'/ready-0.trying') || ! file_exists($directory.'/ready-1.trying')) && microtime(true) < $deadline) {
                usleep(10000);
            }
            $this->assertFileExists($directory.'/ready-0.trying');
            $this->assertFileExists($directory.'/ready-1.trying');
            usleep(150000);
            DB::commit();
            DB::beginTransaction();
            foreach ($processes as $process) {
                $process->wait();
                $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
            }
            $outcomes = array_map(fn (Process $process) => json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR), $processes);

            return $outcomes;
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }
            @unlink($gate);
            @unlink($directory.'/ready-0');
            @unlink($directory.'/ready-1');
            @unlink($directory.'/ready-0.trying');
            @unlink($directory.'/ready-1.trying');
            @rmdir($directory);
            if (DB::transactionLevel() > 0) {
                DB::commit();
                DB::beginTransaction();
            }
        }
    }

    private function cleanRaceFixture(array $requestIds, array $componentIds, array $staffIds, array $bankIds, array $hospitalIds): void
    {
        $donationIds = DB::table('blood_components')->whereIn('id', $componentIds)->pluck('donation_id')->all();
        $bloodUnitIds = DB::table('blood_components')->whereIn('id', $componentIds)->pluck('blood_unit_id')->all();
        $donorIds = DB::table('donations')->whereIn('id', $donationIds)->pluck('donor_profile_id')->all();
        DB::table('request_allocations')->whereIn('request_id', $requestIds)->delete();
        DB::table('requests')->whereIn('id', $requestIds)->delete();
        DB::table('blood_components')->whereIn('id', $componentIds)->delete();
        DB::table('lab_test_results')->whereIn('donation_id', $donationIds)->delete();
        DB::table('blood_units')->whereIn('id', $bloodUnitIds)->delete();
        DB::table('donations')->whereIn('id', $donationIds)->delete();
        DB::table('donor_profiles')->whereIn('id', $donorIds)->delete();
        DB::table('staff_assignments')->whereIn('staff_account_id', $staffIds)->delete();
        DB::table('staff_accounts')->whereIn('id', $staffIds)->delete();
        DB::table('blood_banks')->whereIn('id', $bankIds)->delete();
        DB::table('hospitals')->whereIn('id', $hospitalIds)->delete();
    }
}
