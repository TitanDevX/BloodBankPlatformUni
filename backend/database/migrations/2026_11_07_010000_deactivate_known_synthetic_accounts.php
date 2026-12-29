<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

return new class extends Migration
{
    public function up(): void
    {
        // These exact IDs/emails identify Phase 3's non-operational fixtures.
        // Never broaden this to arbitrary domains or reactivate known passwords.
        $codes = ['network_administrator', 'bank_hrm', 'bank_administrator', 'receptionist',
            'donor_screener', 'collection_staff', 'processing_technician',
            'laboratory_technician', 'inventory_staff', 'hospital_staff'];
        foreach ($codes as $index => $code) {
            DB::transaction(function () use ($index, $code) {
                $query = DB::table('staff_accounts')->where('id', $index + 1)
                    ->where('email', $code.'@example.invalid');
                $fixture = $query->lockForUpdate()->first();
                if (! $fixture) {
                    return;
                }
                $changes = ['active' => false];
                if (Hash::check('synthetic-fixture-not-operational', $fixture->password_hash)) {
                    // Reactivation must never restore the old, public fixture secret.
                    $changes['password_hash'] = Hash::make(bin2hex(random_bytes(32)));
                }
                $query->update($changes);
            });
        }
    }

    public function down(): void
    {
        // Safety deactivation intentionally survives rollback; the domain down
        // migration removes these fixtures. No known-password account is enabled.
    }
};
