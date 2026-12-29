<?php

namespace Tests\Feature;

use App\Models\StaffAccount;
use App\Modules\Accounts\Business\LocalAccounts;
use Database\Seeders\LocalDemoAccountsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LocalAccountTest extends TestCase
{
    use DatabaseTransactions;

    public function test_production_and_disabled_switcher_are_not_available(): void
    {
        config(['local_accounts.enabled' => true]);
        $this->app->instance('env', 'production');
        $this->getJson('/api/v1/local-accounts')->assertNotFound();
        $this->withSession(['_token' => 'demo-token'])->withHeader('X-CSRF-TOKEN', 'demo-token')->postJson('/api/v1/local-accounts/receptionist')->assertNotFound();
        $this->artisan('access:demo-accounts')->assertExitCode(1);
        $this->app->instance('env', 'local');
        config(['local_accounts.enabled' => false]);
        $this->getJson('/api/v1/local-accounts')->assertNotFound();
        $this->artisan('access:demo-accounts')->assertExitCode(1);
    }

    public function test_seeder_supports_both_sign_ins_and_respects_revocation(): void
    {
        $this->assertSame('blood_bank_foundation_test', DB::connection()->getDatabaseName());
        $this->app->instance('env', 'local');
        config(['local_accounts.enabled' => true]);
        $this->getJson('/api/v1/local-accounts')->assertConflict()->assertJsonPath('error.code', 'DEMO_ACCOUNTS_MISSING');
        $this->withSession(['_token' => 'demo-token'])->withHeader('X-CSRF-TOKEN', 'demo-token')
            ->postJson('/api/v1/local-accounts/receptionist')->assertConflict()->assertJsonPath('error.code', 'DEMO_ACCOUNTS_MISSING');
        $this->artisan('access:demo-accounts')->assertSuccessful();
        $this->getJson('/api/v1/local-accounts')->assertOk()->assertJsonCount(10, 'data')
            ->assertJsonMissingPath('data.0.password');
        $this->flushSession();
        $this->postJson('/api/v1/local-accounts/receptionist')->assertStatus(419);

        foreach (LocalDemoAccountsSeeder::EMAILS as $actor => $email) {
            $this->assertSame(LocalAccounts::email($actor), $email);
            $user = StaffAccount::where('email', $email)->firstOrFail();
            $this->assertTrue(Hash::check(LocalDemoAccountsSeeder::PASSWORD, $user->password_hash));
            $this->withSession(['_token' => 'demo-token'])->withHeader('X-CSRF-TOKEN', 'demo-token')->postJson('/api/v1/local-accounts/'.$actor)
                ->assertOk()->assertJsonCount(1, 'data.assignments')->assertJsonPath('data.assignments.0.role.code', $actor);
            $this->passwordLogin($actor)
                ->assertOk()->assertJsonCount(1, 'data.assignments')->assertJsonPath('data.assignments.0.role.code', $actor);
        }

        $user = StaffAccount::where('email', LocalAccounts::email('receptionist'))->firstOrFail();
        $assignment = $user->assignments()->firstOrFail();
        $assignment->update(['removed_at' => now(), 'removed_by_staff_id' => $user->id]);
        $this->artisan('access:demo-accounts')->assertSuccessful();
        $this->assertSame(1, $user->assignments()->count());
        $this->assertNotNull($assignment->fresh()->removed_at);
        $this->assertSame(10, StaffAccount::whereIn('email', LocalDemoAccountsSeeder::EMAILS)->count());
        $this->withSession(['_token' => 'demo-token'])->withHeader('X-CSRF-TOKEN', 'demo-token')
            ->postJson('/api/v1/local-accounts/receptionist')->assertForbidden();
        $this->passwordLogin('receptionist')->assertUnauthorized();
    }

    public function test_existing_picker_hash_is_upgraded_and_demo_credentials_are_loopback_only(): void
    {
        $this->app->instance('env', 'local');
        config(['local_accounts.enabled' => true]);
        $this->seed(LocalDemoAccountsSeeder::class);
        $user = StaffAccount::where('email', LocalAccounts::email('network_administrator'))->firstOrFail();
        $user->update(['password_hash' => Hash::make('Legacy-random-password')]);
        $this->seed(LocalDemoAccountsSeeder::class);
        $this->assertTrue(Hash::check(LocalDemoAccountsSeeder::PASSWORD, $user->fresh()->password_hash));
        $this->passwordLogin('network_administrator')->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.3'])->getJson('/api/v1/local-accounts')->assertNotFound();
        $this->getJson('/api/v1/session')->assertUnauthorized();
        $this->passwordLogin('network_administrator')->assertUnauthorized();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        $this->app->instance('env', 'production');
        $this->passwordLogin('network_administrator')->assertUnauthorized();
        $this->app->instance('env', 'local');
        config(['local_accounts.enabled' => false]);
        $this->passwordLogin('network_administrator')->assertUnauthorized();
    }

    public function test_demo_email_cannot_be_renamed_into_an_ordinary_account(): void
    {
        $this->app->instance('env', 'local');
        config(['local_accounts.enabled' => true]);
        $this->seed(LocalDemoAccountsSeeder::class);
        $user = StaffAccount::where('email', LocalAccounts::email('bank_administrator'))->firstOrFail();
        $this->passwordLogin('network_administrator')->assertOk();
        $this->withSession(['_token' => 'demo-token'])->withHeader('X-CSRF-TOKEN', 'demo-token')
            ->patchJson('/api/v1/staff/'.$user->id, ['email' => 'different@example.test'])
            ->assertUnprocessable()->assertJsonPath('error.fields.email.0', 'Local demo account emails are reserved and cannot be changed.');
        $this->assertSame(LocalAccounts::email('bank_administrator'), $user->fresh()->email);
    }

    public function test_seeder_rejects_nonlocal_mysql_without_connecting(): void
    {
        $this->app->instance('env', 'local');
        config(['local_accounts.enabled' => true, 'database.connections.demo_remote' => [
            'driver' => 'mysql', 'host' => '192.0.2.3', 'database' => 'ignored',
        ]]);
        $original = DB::getDefaultConnection();
        DB::setDefaultConnection('demo_remote');
        try {
            $this->expectExceptionMessage('Demo accounts require a loopback MySQL connection.');
            $this->seed(LocalDemoAccountsSeeder::class);
        } finally {
            DB::setDefaultConnection($original);
        }
    }

    private function passwordLogin(string $actor)
    {
        return $this->withSession(['_token' => 'demo-token'])->withHeader('X-CSRF-TOKEN', 'demo-token')
            ->postJson('/api/v1/login', [
                'email' => LocalDemoAccountsSeeder::EMAILS[$actor],
                'password' => LocalDemoAccountsSeeder::PASSWORD,
            ]);
    }
}
