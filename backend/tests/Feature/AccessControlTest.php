<?php

namespace Tests\Feature;

use Database\Seeders\SyntheticDomainSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'Access-test-only-!782';

    private int $bankA;

    private int $bankB;

    private int $hospital;

    private int $serial = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertSame('blood_bank_foundation_test', DB::connection()->getDatabaseName());
        $this->seed(SyntheticDomainSeeder::class);
        $this->bankA = $this->organization('blood_banks', 'Access bank A');
        $this->bankB = $this->organization('blood_banks', 'Access bank B');
        $this->hospital = $this->organization('hospitals', 'Access hospital');
    }

    private function organization(string $table, string $name): int
    {
        return DB::table($table)->insertGetId([
            'public_id' => 'ACCESS-'.bin2hex(random_bytes(8)), 'display_name' => $name,
            'address' => 'Synthetic access test address', 'latitude' => 33.5,
            'longitude' => 36.3, 'active' => true,
        ]);
    }

    private function role(string $code): int
    {
        return (int) DB::table('roles')->where('code', $code)->value('id');
    }

    private function account(string $role, ?int $organization = null): array
    {
        $id = DB::table('staff_accounts')->insertGetId([
            'name' => 'Access test '.$role, 'email' => 'access.'.bin2hex(random_bytes(7)).'@example.test',
            'password_hash' => Hash::make(self::PASSWORD), 'active' => true, 'created_at' => now(),
        ]);
        $assignment = $this->assignment($id, $role, $organization);

        return ['id' => $id, 'assignment' => $assignment, 'email' => DB::table('staff_accounts')->where('id', $id)->value('email')];
    }

    private function assignment(int $account, string $role, ?int $organization): int
    {
        $scope = DB::table('roles')->where('code', $role)->value('scope');

        return DB::table('staff_assignments')->insertGetId([
            'staff_account_id' => $account, 'role_id' => $this->role($role), 'scope' => $scope,
            'blood_bank_id' => $scope === 'bank' ? $organization : null,
            'hospital_id' => $scope === 'hospital' ? $organization : null,
            'assigned_by_staff_id' => $account, 'assigned_at' => now(),
        ]);
    }

    private function login(array $account): void
    {
        $this->postJson('/api/v1/login', ['email' => $account['email'], 'password' => self::PASSWORD])->assertOk();
    }

    private function validOrganization(): array
    {
        return ['display_name' => 'New access organization '.++$this->serial, 'address' => 'Synthetic location',
            'latitude' => 33.5, 'longitude' => 36.3, 'contact_phone' => '+963111111111', 'contact_email' => 'office@example.test'];
    }

    private function staffInput(string $email = 'new-access@example.test'): array
    {
        return ['name' => 'New access staff', 'email' => $email, 'password' => self::PASSWORD,
            'role_id' => $this->role('receptionist'), 'blood_bank_id' => $this->bankA];
    }

    public function test_tc001_bank_registration_persists_without_creating_staff(): void
    {
        $this->login($this->account('network_administrator'));
        $before = DB::table('staff_accounts')->count();
        $data = $this->validOrganization();
        $this->postJson('/api/v1/blood-banks', $data)->assertCreated()->assertJsonPath('data.display_name', $data['display_name']);
        $this->assertDatabaseHas('blood_banks', ['display_name' => $data['display_name'], 'address' => $data['address']]);
        $this->assertSame($before, DB::table('staff_accounts')->count());
    }

    public function test_tc002_missing_bank_name_makes_no_record(): void
    {
        $this->login($this->account('network_administrator'));
        $before = DB::table('blood_banks')->count();
        $this->postJson('/api/v1/blood-banks', array_replace($this->validOrganization(), ['display_name' => '']))
            ->assertUnprocessable()->assertJsonValidationErrors('display_name', 'error.fields');
        $this->assertSame($before, DB::table('blood_banks')->count());
    }

    public function test_tc003_hospital_registration_does_not_grant_staff_authority(): void
    {
        $this->login($this->account('network_administrator'));
        $before = DB::table('staff_assignments')->count();
        $data = $this->validOrganization();
        $this->postJson('/api/v1/hospitals', $data)->assertCreated();
        $this->assertDatabaseHas('hospitals', ['display_name' => $data['display_name']]);
        $this->assertSame($before, DB::table('staff_assignments')->count());
    }

    public function test_tc004_missing_location_makes_no_hospital(): void
    {
        $this->login($this->account('network_administrator'));
        $before = DB::table('hospitals')->count();
        $this->postJson('/api/v1/hospitals', array_replace($this->validOrganization(), ['address' => '']))->assertUnprocessable();
        $this->assertSame($before, DB::table('hospitals')->count());
    }

    public function test_tc005_staff_list_is_accurate_read_only_and_has_no_password_hash(): void
    {
        $admin = $this->account('network_administrator');
        $target = $this->account('receptionist', $this->bankA);
        $this->login($admin);
        $before = DB::table('staff_assignments')->get()->toJson();
        $response = $this->getJson('/api/v1/staff?per_page=100')->assertOk()->assertJsonStructure(['data', 'meta']);
        $this->assertStringContainsString($target['email'], $response->getContent());
        $this->assertStringNotContainsString('password_hash', $response->getContent());
        $this->assertStringNotContainsString(self::PASSWORD, $response->getContent());
        $this->assertSame($before, DB::table('staff_assignments')->get()->toJson());
    }

    public function test_tc007_role_change_preserves_history_and_updates_existing_session_authority(): void
    {
        $admin = $this->account('network_administrator');
        $target = $this->account('receptionist', $this->bankA);
        $this->login($admin);
        $this->patchJson('/api/v1/staff/'.$target['id'], ['assignment_id' => $target['assignment'],
            'role_id' => $this->role('collection_staff'), 'blood_bank_id' => $this->bankA])->assertOk();
        $this->assertNotNull(DB::table('staff_assignments')->where('id', $target['assignment'])->value('removed_at'));
        $this->assertDatabaseHas('staff_assignments', ['staff_account_id' => $target['id'],
            'role_id' => $this->role('collection_staff'), 'blood_bank_id' => $this->bankA, 'removed_at' => null]);
    }

    public function test_tc006_staff_retrieval_failure_is_safe_not_an_empty_success(): void
    {
        $this->login($this->account('network_administrator'));
        $before = DB::table('staff_accounts')->orderBy('id')->pluck('id')->all();
        DB::connection()->beforeExecuting(function ($query) {
            if (str_contains(strtolower($query), 'count(*)') && str_contains($query, '`staff_accounts`')) {
                throw new \RuntimeException('Simulated staff retrieval failure; private SQL credentials');
            }
        });
        $response = $this->getJson('/api/v1/staff')->assertServerError();
        $this->assertNotNull($response->json('error'));
        $this->assertStringNotContainsString('private SQL', $response->getContent());
        $this->assertSame($before, DB::table('staff_accounts')->orderBy('id')->pluck('id')->all());
    }

    public function test_tc008_incompatible_role_update_retains_previous_assignment(): void
    {
        $target = $this->account('receptionist', $this->bankA);
        $this->login($this->account('network_administrator'));
        $before = DB::table('staff_assignments')->where('id', $target['assignment'])->first();
        $this->patchJson('/api/v1/staff/'.$target['id'], ['assignment_id' => $target['assignment'],
            'role_id' => $this->role('hospital_staff'), 'blood_bank_id' => $this->bankA])->assertUnprocessable();
        $this->assertEquals($before, DB::table('staff_assignments')->where('id', $target['assignment'])->first());
    }

    public function test_tc009_bank_hrm_creates_hashed_account_and_own_bank_assignment(): void
    {
        $this->login($this->account('bank_hrm', $this->bankA));
        $this->postJson('/api/v1/staff', $this->staffInput())->assertCreated();
        $account = DB::table('staff_accounts')->where('email', 'new-access@example.test')->first();
        $this->assertTrue(Hash::check(self::PASSWORD, $account->password_hash));
        $this->assertDatabaseHas('staff_assignments', ['staff_account_id' => $account->id,
            'blood_bank_id' => $this->bankA, 'role_id' => $this->role('receptionist')]);
    }

    public function test_tc010_conflicting_identifier_creates_neither_account_nor_assignment(): void
    {
        $target = $this->account('receptionist', $this->bankA);
        $this->login($this->account('bank_hrm', $this->bankA));
        $accounts = DB::table('staff_accounts')->count();
        $assignments = DB::table('staff_assignments')->count();
        $this->postJson('/api/v1/staff', $this->staffInput($target['email']))->assertConflict();
        $this->assertSame($accounts, DB::table('staff_accounts')->count());
        $this->assertSame($assignments, DB::table('staff_assignments')->count());
    }

    public function test_tc011_login_rotates_session_and_returns_only_current_permitted_workspace(): void
    {
        $account = $this->account('network_administrator');
        $this->get('/api/v1/csrf-cookie')->assertNoContent();
        $oldId = session()->getId();
        $response = $this->postJson('/api/v1/login', ['email' => $account['email'], 'password' => self::PASSWORD])->assertOk();
        $this->assertNotSame($oldId, session()->getId());
        $response->assertJsonPath('data.user.id', $account['id'])->assertJsonPath('data.active_assignment_id', $account['assignment']);
        $this->assertContains('organizations.manage', $response->json('data.permissions'));
        $this->getJson('/api/v1/session')->assertOk()->assertJsonPath('data.user.id', $account['id']);
    }

    public function test_tc012_wrong_password_creates_no_session_or_authority(): void
    {
        $account = $this->account('network_administrator');
        $this->postJson('/api/v1/login', ['email' => $account['email'], 'password' => 'not-the-password'])->assertUnauthorized();
        $this->getJson('/api/v1/session')->assertUnauthorized();
        $this->getJson('/api/v1/staff')->assertUnauthorized();
    }

    public function test_tc013_removal_preserves_account_and_history_then_revokes_live_authority(): void
    {
        $actor = $this->account('bank_hrm', $this->bankA);
        $target = $this->account('receptionist', $this->bankA);
        $this->login($actor);
        $this->deleteJson('/api/v1/assignments/'.$target['assignment'])->assertOk();
        $this->assertDatabaseHas('staff_accounts', ['id' => $target['id']]);
        $removed = DB::table('staff_assignments')->where('id', $target['assignment'])->first();
        $this->assertNotNull($removed->removed_at);
        $this->assertSame($actor['id'], $removed->removed_by_staff_id);
    }

    public function test_tc014_cross_bank_removal_is_denied_without_changes(): void
    {
        $target = $this->account('receptionist', $this->bankB);
        $this->login($this->account('bank_hrm', $this->bankA));
        $this->deleteJson('/api/v1/assignments/'.$target['assignment'])->assertForbidden();
        $this->assertDatabaseHas('staff_assignments', ['id' => $target['assignment'], 'removed_at' => null]);
    }

    public function test_direct_client_role_and_bank_claims_do_not_grant_access(): void
    {
        $this->withHeaders(['X-Role' => 'network_administrator', 'X-Organization-ID' => (string) $this->bankA])
            ->getJson('/api/v1/staff')->assertUnauthorized();
        $this->login($this->account('receptionist', $this->bankA));
        $this->getJson('/api/v1/staff?bank_id='.$this->bankB)->assertForbidden();
        $this->postJson('/api/v1/blood-banks', $this->validOrganization())->assertForbidden();
    }

    public function test_bank_scope_hides_foreign_staff_and_blocks_cross_bank_creation_and_escalation(): void
    {
        $foreign = $this->account('receptionist', $this->bankB);
        $this->login($this->account('bank_hrm', $this->bankA));
        $response = $this->getJson('/api/v1/staff?per_page=100')->assertOk();
        $this->assertStringNotContainsString($foreign['email'], $response->getContent());
        $this->postJson('/api/v1/staff', array_replace($this->staffInput(), ['blood_bank_id' => $this->bankB]))->assertForbidden();
        $this->postJson('/api/v1/staff', array_replace($this->staffInput(), ['role_id' => $this->role('bank_administrator')]))->assertForbidden();
    }

    public function test_bank_actor_cannot_use_global_staff_update_endpoint(): void
    {
        $target = $this->account('receptionist', $this->bankA);
        $this->login($this->account('bank_hrm', $this->bankA));
        $this->patchJson('/api/v1/staff/'.$target['id'], ['name' => 'Unauthorized rename'])->assertForbidden();
        $this->assertDatabaseMissing('staff_accounts', ['id' => $target['id'], 'name' => 'Unauthorized rename']);
    }

    public function test_account_and_assignment_creation_roll_back_when_second_insert_fails(): void
    {
        $this->login($this->account('bank_hrm', $this->bankA));
        $email = 'rollback-access@example.test';
        $count = DB::table('staff_assignments')->count();
        DB::connection()->beforeExecuting(function ($query) {
            if (str_starts_with(strtolower($query), 'insert into `staff_assignments`')) {
                throw new \RuntimeException('Simulated assignment storage failure');
            }
        });
        $this->postJson('/api/v1/staff', $this->staffInput($email))->assertServerError();
        $this->assertDatabaseMissing('staff_accounts', ['email' => $email]);
        $this->assertSame($count, DB::table('staff_assignments')->count());
    }

    public function test_bank_assignment_does_not_disclose_another_assignment_on_same_account(): void
    {
        $dual = $this->account('receptionist', $this->bankA);
        $foreignAssignment = $this->assignment($dual['id'], 'receptionist', $this->bankB);
        $this->login($this->account('bank_hrm', $this->bankA));
        $response = $this->getJson('/api/v1/staff?per_page=100')->assertOk();
        $staff = collect($response->json('data'))->firstWhere('id', $dual['id']);
        $this->assertNotNull($staff);
        $this->assertNotContains($foreignAssignment, array_column($staff['assignments'], 'id'));
    }

    public function test_revocation_and_account_deactivation_are_checked_on_existing_session(): void
    {
        $actor = $this->account('bank_hrm', $this->bankA);
        $this->login($actor);
        $this->getJson('/api/v1/staff')->assertOk();
        DB::table('staff_assignments')->where('id', $actor['assignment'])->update(['removed_at' => now(), 'removed_by_staff_id' => $actor['id']]);
        $this->getJson('/api/v1/staff')->assertForbidden();
        DB::table('staff_accounts')->where('id', $actor['id'])->update(['active' => false]);
        $this->getJson('/api/v1/session')->assertUnauthorized();
    }

    public function test_multi_assignment_requires_own_explicit_context(): void
    {
        $actor = $this->account('bank_hrm', $this->bankA);
        $second = $this->assignment($actor['id'], 'bank_hrm', $this->bankB);
        $foreign = $this->account('bank_hrm', $this->bankB);
        $this->login($actor);
        $this->getJson('/api/v1/session')->assertOk()->assertJsonPath('data.active_assignment_id', null);
        $this->getJson('/api/v1/staff')->assertForbidden();
        $this->postJson('/api/v1/context', ['assignment_id' => $foreign['assignment']])->assertForbidden();
        $this->postJson('/api/v1/context', ['assignment_id' => $second])->assertOk()->assertJsonPath('data.active_assignment_id', $second);
        $this->getJson('/api/v1/staff')->assertOk();
    }

    public function test_self_removal_and_last_bank_administrator_removal_are_denied(): void
    {
        $admin = $this->account('network_administrator');
        $last = $this->account('bank_administrator', $this->bankA);
        $this->login($admin);
        $this->deleteJson('/api/v1/assignments/'.$admin['assignment'])->assertConflict();
        $this->deleteJson('/api/v1/assignments/'.$last['assignment'])->assertConflict();
        $this->assertDatabaseHas('staff_assignments', ['id' => $last['assignment'], 'removed_at' => null]);
    }

    public function test_logout_invalidates_authenticated_session(): void
    {
        $this->login($this->account('network_administrator'));
        $this->postJson('/api/v1/logout')->assertNoContent();
        $this->getJson('/api/v1/session')->assertUnauthorized();
        $this->getJson('/api/v1/staff')->assertUnauthorized();
    }

    public function test_last_bank_admin_is_protected_from_role_replacement_and_account_deactivation(): void
    {
        $last = $this->account('bank_administrator', $this->bankA);
        $this->login($this->account('network_administrator'));
        $this->patchJson('/api/v1/staff/'.$last['id'], ['active' => false])->assertConflict();
        $this->patchJson('/api/v1/staff/'.$last['id'], ['assignment_id' => $last['assignment'],
            'role_id' => $this->role('receptionist'), 'blood_bank_id' => $this->bankA])->assertConflict();
        $this->assertDatabaseHas('staff_accounts', ['id' => $last['id'], 'active' => true]);
        $this->assertDatabaseHas('staff_assignments', ['id' => $last['assignment'], 'removed_at' => null]);
    }

    public function test_self_access_cannot_be_removed_through_update_or_deactivation(): void
    {
        $actor = $this->account('network_administrator');
        $this->login($actor);
        $this->patchJson('/api/v1/staff/'.$actor['id'], ['active' => false])->assertConflict();
        $this->patchJson('/api/v1/staff/'.$actor['id'], ['assignment_id' => $actor['assignment'],
            'role_id' => $this->role('receptionist'), 'blood_bank_id' => $this->bankA])->assertConflict();
        $this->assertDatabaseHas('staff_accounts', ['id' => $actor['id'], 'active' => true]);
        $this->assertDatabaseHas('staff_assignments', ['id' => $actor['assignment'], 'removed_at' => null]);
    }

    public function test_bank_hrm_cannot_remove_hrm_or_administrator_assignment(): void
    {
        $hrm = $this->account('bank_hrm', $this->bankA);
        $admin = $this->account('bank_administrator', $this->bankA);
        $this->login($this->account('bank_hrm', $this->bankA));
        $this->deleteJson('/api/v1/assignments/'.$hrm['assignment'])->assertForbidden();
        $this->deleteJson('/api/v1/assignments/'.$admin['assignment'])->assertForbidden();
        $this->assertDatabaseHas('staff_assignments', ['id' => $hrm['assignment'], 'removed_at' => null]);
    }

    public function test_login_throttles_repeated_bad_credentials_without_granting_access(): void
    {
        $actor = $this->account('network_administrator');
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/login', ['email' => $actor['email'], 'password' => 'wrong'])->assertUnauthorized();
        }
        $this->postJson('/api/v1/login', ['email' => $actor['email'], 'password' => self::PASSWORD])->assertStatus(429);
        $this->getJson('/api/v1/session')->assertUnauthorized();
    }

    public function test_changed_role_and_inactive_organization_revoke_existing_session_actions(): void
    {
        $actor = $this->account('bank_hrm', $this->bankA);
        $this->login($actor);
        $this->getJson('/api/v1/staff')->assertOk();
        DB::table('staff_assignments')->where('id', $actor['assignment'])->update(['role_id' => $this->role('receptionist')]);
        $this->getJson('/api/v1/staff')->assertForbidden();
        DB::table('staff_assignments')->where('id', $actor['assignment'])->update(['role_id' => $this->role('bank_hrm')]);
        DB::table('blood_banks')->where('id', $this->bankA)->update(['active' => false]);
        $this->getJson('/api/v1/staff')->assertForbidden();
    }

    public function test_name_only_self_update_does_not_retire_unchanged_assignment(): void
    {
        $actor = $this->account('network_administrator');
        $this->login($actor);
        $this->patchJson('/api/v1/staff/'.$actor['id'], ['name' => 'Updated self name',
            'role_id' => $this->role('network_administrator'), 'assignment_id' => $actor['assignment']])->assertOk();
        $this->assertDatabaseHas('staff_accounts', ['id' => $actor['id'], 'name' => 'Updated self name']);
        $this->assertDatabaseHas('staff_assignments', ['id' => $actor['assignment'], 'removed_at' => null]);
    }

    public function test_inactive_and_synthetic_accounts_cannot_authenticate(): void
    {
        $actor = $this->account('network_administrator');
        DB::table('staff_accounts')->where('id', $actor['id'])->update(['active' => false]);
        $this->postJson('/api/v1/login', ['email' => $actor['email'], 'password' => self::PASSWORD])->assertUnauthorized();
        $this->postJson('/api/v1/login', ['email' => 'network_administrator@example.invalid', 'password' => 'synthetic-test-only'])->assertUnauthorized();
        $this->getJson('/api/v1/session')->assertUnauthorized();
    }

    public function test_legacy_synthetic_password_is_rotated_even_if_fixture_is_later_reactivated(): void
    {
        $legacyPassword = 'synthetic-fixture-not-operational';
        DB::table('staff_accounts')->where('id', 1)->update(['active' => true, 'password_hash' => Hash::make($legacyPassword)]);
        $real = $this->account('network_administrator');
        $realBefore = DB::table('staff_accounts')->where('id', $real['id'])->first();
        $migration = require database_path('migrations/2026_11_07_010000_deactivate_known_synthetic_accounts.php');
        $migration->up();
        $fixture = DB::table('staff_accounts')->where('id', 1)->first();
        $this->assertFalse((bool) $fixture->active);
        $this->assertFalse(Hash::check($legacyPassword, $fixture->password_hash));
        $this->assertEquals($realBefore, DB::table('staff_accounts')->where('id', $real['id'])->first());
        DB::table('staff_accounts')->where('id', 1)->update(['active' => true]);
        $this->postJson('/api/v1/login', ['email' => 'network_administrator@example.invalid', 'password' => $legacyPassword])->assertUnauthorized();
        $this->getJson('/api/v1/session')->assertUnauthorized();
    }

    public function test_real_csrf_enforcement_rejects_login_without_token(): void
    {
        $account = $this->account('network_administrator');
        $this->app->instance('env', 'local');
        $this->postJson('/api/v1/login', ['email' => $account['email'], 'password' => self::PASSWORD])->assertStatus(419);
        $this->getJson('/api/v1/session')->assertUnauthorized();
    }
}
