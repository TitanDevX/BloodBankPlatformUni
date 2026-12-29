<?php

// Testing-only setup/assertion bridge. Never registered as an application route.
putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';
$_SERVER['APP_ENV'] = 'testing';
require __DIR__.'/../../backend/vendor/autoload.php';
$app = require __DIR__.'/../../backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = Illuminate\Support\Facades\DB::connection();
if ($db->getDriverName() !== 'mysql' || $db->getDatabaseName() !== 'blood_bank_foundation_test') {
    throw new RuntimeException('Intake fixtures require only the dedicated MySQL test schema.');
}
$action = $argv[1] ?? 'snapshot';
if ($action === 'reset') {
    Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);
    Illuminate\Support\Facades\Artisan::call('db:seed', ['--force' => true]);
    $roles = $db->table('roles')->pluck('id', 'code');
    $password = 'Intake-browser-test-only-!628';
    $accounts = [];
    foreach ([['reception', 'receptionist', 1], ['reception2', 'receptionist', 1], ['foreign', 'receptionist', 2],
        ['screener', 'donor_screener', 1], ['screener2', 'donor_screener', 1], ['foreignscreener', 'donor_screener', 2],
        ['admin', 'network_administrator', null]] as [$name, $role, $bank]) {
        $id = $db->table('staff_accounts')->insertGetId(['name' => 'Intake '.$name, 'email' => 'phase5.'.$name.'@example.test',
            'password_hash' => Illuminate\Support\Facades\Hash::make($password), 'active' => true, 'created_at' => now()]);
        $assignment = $db->table('staff_assignments')->insertGetId(['staff_account_id' => $id, 'role_id' => $roles[$role],
            'scope' => $bank ? 'bank' : 'system', 'blood_bank_id' => $bank, 'hospital_id' => null,
            'assigned_by_staff_id' => $id, 'assigned_at' => now()]);
        $accounts[$name] = ['id' => $id, 'assignment' => $assignment, 'email' => 'phase5.'.$name.'@example.test'];
    }
    $donors = [];
    foreach (['known' => 'Known donor', 'queued' => 'Queued donor', 'foreign' => 'Foreign active donor',
        'newattempt' => 'Ready donor', 'race' => 'Race donor', 'same1' => 'Shared Name', 'same2' => 'Shared Name'] as $key => $name) {
        $donors[$key] = $db->table('donor_profiles')->insertGetId(['donor_reference' => 'P5-D-'.strtoupper($key),
            'full_name' => $name, 'date_of_birth' => '1990-02-03', 'national_id' => 'P5-ID-'.strtoupper($key),
            'phone' => '+963 111 222 333', 'address' => 'Synthetic intake address', 'created_at' => now()]);
    }
    $attempts = [];
    foreach ([['known', 'assessment_deferred', 1], ['queued', 'Pending', 1], ['foreign', 'Collecting', 2]] as [$key, $status, $bank]) {
        $attempts[$key] = $db->table('donations')->insertGetId(['donation_reference' => 'P5-A-'.strtoupper($key),
            'donor_profile_id' => $donors[$key], 'blood_bank_id' => $bank,
            'registered_by_staff_id' => $accounts[$bank === 1 ? 'reception' : 'foreign']['id'],
            'status' => $status, 'registered_at' => now()]);
    }
    $db->table('assessment_results')->insert(['donation_id' => $attempts['known'], 'answers' => json_encode(['note' => 'Prior synthetic decision']),
        'weight_kg' => 70, 'hemoglobin_g_dl' => 14, 'systolic_bp_mmhg' => 120, 'diastolic_bp_mmhg' => 80,
        'pulse_bpm' => 72, 'temperature_c' => 36.8, 'final_decision' => 'Deferred', 'deferral_type' => 'permanent',
        'deferral_reason' => 'Prior synthetic manual reason', 'deferral_until' => null,
        'assessed_by_staff_id' => $accounts['screener']['id'], 'assessed_at' => now()]);
    echo json_encode(['accounts' => $accounts, 'donors' => $donors, 'attempts' => $attempts, 'bank' => 1, 'other_bank' => 2], JSON_THROW_ON_ERROR);
    exit;
}
if ($action === 'snapshot') {
    echo json_encode(['donors' => $db->table('donor_profiles')->orderBy('id')->get(),
        'attempts' => $db->table('donations')->orderBy('id')->get(), 'assessments' => $db->table('assessment_results')->orderBy('id')->get(),
        'units' => $db->table('blood_units')->orderBy('id')->get(), 'labs' => $db->table('lab_test_results')->orderBy('id')->get()], JSON_THROW_ON_ERROR);
    exit;
}
throw new RuntimeException('Unknown intake fixture action.');
