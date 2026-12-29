<?php

// Isolated browser-test setup/assertions. Never exposed as an HTTP route.
putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';
$_SERVER['APP_ENV'] = 'testing';
require __DIR__.'/../../backend/vendor/autoload.php';
$app = require __DIR__.'/../../backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::connection();
if ($db->getDriverName() !== 'mysql' || $db->getDatabaseName() !== 'blood_bank_foundation_test') {
    throw new RuntimeException('Browser fixtures require the dedicated MySQL test database.');
}
$action = $argv[1] ?? 'snapshot';
$password = 'Access-test-only-!782';
if ($action === 'reset') {
    Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);
    Illuminate\Support\Facades\Artisan::call('db:seed', ['--force' => true]);
    $roleIds = $db->table('roles')->pluck('id', 'code');
    $accounts = [];
    foreach ([['admin', 'network_administrator', null], ['admin2', 'network_administrator', null], ['hrm', 'bank_hrm', 1],
        ['bankadmin', 'bank_administrator', 1], ['bankadmin2', 'bank_administrator', 1],
        ['target', 'receptionist', 1], ['foreign', 'receptionist', 2]] as [$name, $role, $bank]) {
        $id = $db->table('staff_accounts')->insertGetId(['name' => 'Access '.$name,
            'email' => 'phase4.'.$name.'@example.test', 'password_hash' => Illuminate\Support\Facades\Hash::make($password),
            'active' => true, 'created_at' => now()]);
        $assignment = $db->table('staff_assignments')->insertGetId(['staff_account_id' => $id, 'role_id' => $roleIds[$role],
            'scope' => $bank ? 'bank' : 'system', 'blood_bank_id' => $bank, 'hospital_id' => null,
            'assigned_by_staff_id' => $id, 'assigned_at' => now()]);
        $accounts[$name] = ['id' => $id, 'assignment' => $assignment, 'email' => 'phase4.'.$name.'@example.test'];
    }
    $db->table('donations')->insert(['donation_reference' => 'ACCESS-HISTORY-RETAIN', 'donor_profile_id' => 1,
        'blood_bank_id' => 1, 'registered_by_staff_id' => $accounts['target']['id'],
        'status' => 'initial_screening_queue', 'registered_at' => now()]);
    echo json_encode(['accounts' => $accounts, 'roles' => $roleIds, 'bank' => 1, 'other_bank' => 2], JSON_THROW_ON_ERROR);
    exit;
}
if ($action === 'snapshot') {
    $accounts = $db->table('staff_accounts')->select('id', 'name', 'email', 'active')->orderBy('id')->get();
    echo json_encode(['banks' => $db->table('blood_banks')->get(), 'hospitals' => $db->table('hospitals')->get(),
        'accounts' => $accounts, 'assignments' => $db->table('staff_assignments')->get(),
        'donations' => $db->table('donations')->count()], JSON_THROW_ON_ERROR);
    exit;
}
throw new RuntimeException('Unknown fixture action.');
