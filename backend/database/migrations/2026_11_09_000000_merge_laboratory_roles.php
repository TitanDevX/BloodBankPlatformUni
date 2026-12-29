<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $finalizer = DB::table('roles')->where('code', 'laboratory_finalizer')->value('id');
            if ($finalizer === null) {
                return;
            }

            $technician = DB::table('roles')->where('code', 'laboratory_technician')->value('id');
            if ($technician === null) {
                DB::table('roles')->where('id', $finalizer)->update([
                    'code' => 'laboratory_technician',
                    'display_name' => 'Laboratory Technician',
                ]);

                return;
            }

            DB::table('staff_assignments')->where('role_id', $finalizer)->update(['role_id' => $technician]);
            DB::table('roles')->where('id', $finalizer)->delete();
        });
    }

    public function down(): void
    {
        // A merged assignment cannot be split reliably without a pre-migration backup.
    }
};
