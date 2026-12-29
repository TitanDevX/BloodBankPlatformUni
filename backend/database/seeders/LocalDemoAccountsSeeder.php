<?php

namespace Database\Seeders;

use App\Models\BloodBank;
use App\Models\Hospital;
use App\Models\Role;
use App\Models\StaffAccount;
use App\Modules\Accounts\Business\LocalAccounts;
use App\Modules\Accounts\Business\SessionAccess;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class LocalDemoAccountsSeeder extends Seeder
{
    // Sign in at http://127.0.0.1:5173/sign-in using any email below.
    // These are public, local-only demo credentials.
    public const PASSWORD = 'BloodBankDemo!2026';

    public const EMAILS = [
        'network_administrator' => 'local-demo.network_administrator@example.invalid',
        'bank_hrm' => 'local-demo.bank_hrm@example.invalid',
        'bank_administrator' => 'local-demo.bank_administrator@example.invalid',
        'receptionist' => 'local-demo.receptionist@example.invalid',
        'donor_screener' => 'local-demo.donor_screener@example.invalid',
        'collection_staff' => 'local-demo.collection_staff@example.invalid',
        'processing_technician' => 'local-demo.processing_technician@example.invalid',
        'laboratory_technician' => 'local-demo.laboratory_technician@example.invalid',
        'inventory_staff' => 'local-demo.inventory_staff@example.invalid',
        'hospital_staff' => 'local-demo.hospital_staff@example.invalid',
    ];

    public function run(SessionAccess $access): void
    {
        if (! LocalAccounts::enabled()) {
            throw new RuntimeException('Demo accounts require APP_ENV=local and LOCAL_ACCOUNT_SWITCHER=true.');
        }

        $connection = DB::connection();
        if ($connection->getDriverName() === 'mysql'
            && ! in_array($connection->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)) {
            throw new RuntimeException('Demo accounts require a loopback MySQL connection.');
        }

        DB::transaction(function () use ($access) {
            $fields = ['address' => 'Local demonstration', 'latitude' => 33.5, 'longitude' => 36.3, 'active' => true];
            $bank = BloodBank::firstOrCreate(['public_id' => LocalAccounts::BANK], $fields + ['display_name' => 'Local Demo Bank']);
            $hospital = Hospital::firstOrCreate(['public_id' => LocalAccounts::HOSPITAL], $fields + ['display_name' => 'Local Demo Hospital']);
            foreach (LocalAccounts::ACTORS as $actor => $label) {
                $scope = LocalAccounts::scope($actor);
                $role = Role::firstOrCreate(['code' => $actor], ['display_name' => $label, 'scope' => $scope]);
                if ($role->scope !== $scope) {
                    throw new RuntimeException("Unexpected scope for the {$actor} role.");
                }

                $email = self::EMAILS[$actor];
                $user = StaffAccount::where('email', $email)->first();
                if (! $user) {
                    $user = StaffAccount::create([
                        'email' => $email, 'name' => $label.' (demo)', 'active' => true,
                        'password_hash' => Hash::make(self::PASSWORD), 'created_at' => now(),
                    ]);
                    $user->assignments()->create([
                        'role_id' => $role->id, 'scope' => $scope,
                        'blood_bank_id' => $scope === 'bank' ? $bank->id : null,
                        'hospital_id' => $scope === 'hospital' ? $hospital->id : null,
                        'assigned_by_staff_id' => $user->id, 'assigned_at' => now(),
                    ]);
                } elseif ($user->active && $access->assignments($user)->isNotEmpty()
                    && ! Hash::check(self::PASSWORD, $user->password_hash)) {
                    // Upgrade eligible accounts created by the earlier picker setup.
                    $user->update(['password_hash' => Hash::make(self::PASSWORD)]);
                }
            }
        }, 3);
    }
}
