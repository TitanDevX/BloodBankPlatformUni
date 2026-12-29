<?php

use App\Models\Role;
use App\Models\StaffAccount;
use App\Modules\Accounts\Business\LocalAccounts;
use Database\Seeders\LocalDemoAccountsSeeder;
use Database\Seeders\LocalDemoBloodBankSeeder;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('access:bootstrap {--email=} {--name=} {--password-stdin}', function () {
    if (! app()->environment(['local', 'testing'])) {
        $this->error('Local administrator bootstrap is available only in local/testing.');

        return 1;
    }
    $email = $this->option('email') ?: $this->ask('Administrator email');
    $name = $this->option('name') ?: $this->ask('Administrator name');
    $password = $this->option('password-stdin')
        ? rtrim(stream_get_contents(STDIN), "\r\n") : $this->secret('Administrator password (at least 12 characters)');
    $validator = Validator::make(compact('email', 'name', 'password'), [
        'email' => ['required', 'email', 'max:255'], 'name' => ['required', 'string', 'max:255'],
        'password' => ['required', 'string', 'min:12', 'max:255'],
    ]);
    if ($validator->fails()) {
        $this->error('Enter a valid email, name and password of at least 12 characters.');

        return 1;
    }
    if (LocalAccounts::actorForEmail($email) !== null) {
        $this->error('That email is reserved for the local demo seeder.');

        return 1;
    }
    if (StaffAccount::where('email', $email)->exists()) {
        $this->error('That email is already registered. No account was changed.');

        return 1;
    }
    DB::transaction(function () use ($email, $name, $password) {
        $role = Role::firstOrCreate(['code' => 'network_administrator'], [
            'display_name' => 'Network Administrator', 'scope' => 'system',
        ]);
        if ($role->scope !== 'system') {
            throw new RuntimeException('The Network Administrator role scope must be system.');
        }
        $staff = StaffAccount::create([
            'name' => $name, 'email' => $email, 'password_hash' => Hash::make($password),
            'active' => true, 'created_at' => now(),
        ]);
        $staff->assignments()->create(['role_id' => $role->id, 'scope' => 'system',
            'assigned_by_staff_id' => $staff->id, 'assigned_at' => now()]);
    });
    $this->info('Local Network Administrator created. Credentials were not printed.');

    return 0;
})->purpose('Create an explicit local administrator; never reuses synthetic fixture accounts');

Artisan::command('access:demo-accounts', function () {
    if (! LocalAccounts::enabled()) {
        $this->error('Demo accounts require APP_ENV=local and LOCAL_ACCOUNT_SWITCHER=true.');

        return 1;
    }

    return $this->call('db:seed', ['--class' => LocalDemoAccountsSeeder::class]);
})->purpose('Provision explicit local-only demo actors for the account picker');

Artisan::command('demo:seed-data', function () {
    if (! LocalAccounts::enabled()) {
        $this->error('Demo data requires APP_ENV=local and LOCAL_ACCOUNT_SWITCHER=true.');

        return 1;
    }

    return $this->call('db:seed', ['--class' => LocalDemoBloodBankSeeder::class]);
})->purpose('Seed local demo accounts, donations, stock and rolling hospital demand history');
