<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Exact identifiers must not merge case/accent variants under the
        // framework's default case-insensitive collation. The existing unique
        // key remains the concurrent-registration authority; null stays optional.
        DB::statement('ALTER TABLE donor_profiles MODIFY national_id VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL');
    }

    public function down(): void
    {
        // MySQL fails safely if case-distinct identifiers would conflict under
        // the old collation. Operators must resolve that conflict before rollback.
        DB::statement('ALTER TABLE donor_profiles MODIFY national_id VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL');
    }
};
