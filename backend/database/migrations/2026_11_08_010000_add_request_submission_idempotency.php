<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requests', function (Blueprint $table) {
            $table->string('submission_idempotency_key', 128)->nullable();
            $table->string('submission_payload_hash', 64)->nullable();
            $table->unique(['hospital_id', 'submitted_by_staff_id', 'submission_idempotency_key'], 'request_submission_idempotency_unique');
        });
        if (! Schema::hasIndex('requests', 'requests_hospital_id_idx')) {
            Schema::table('requests', fn (Blueprint $table) => $table->index('hospital_id', 'requests_hospital_id_idx'));
        }
    }

    public function down(): void
    {
        Schema::table('requests', function (Blueprint $table) {
            $table->dropUnique('request_submission_idempotency_unique');
            $table->dropColumn(['submission_idempotency_key', 'submission_payload_hash']);
        });
        // The named hospital key remains as support for the base-schema foreign key.
    }
};
