<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blood_components', function (Blueprint $table) {
            $table->string('expiry_rule_code')->nullable()->after('expires_at');
        });

        Schema::table('lab_test_results', function (Blueprint $table) {
            $table->dateTime('recorded_at', 6)->nullable()->after('recorded_by_staff_id');
            $table->unsignedBigInteger('finalized_by_staff_id')->nullable()->after('recorded_at');
            $table->dateTime('finalized_at', 6)->nullable()->after('finalized_by_staff_id');
            $table->dateTime('completed_at', 6)->nullable()->change();
            $table->foreign('finalized_by_staff_id')->references('id')->on('staff_accounts')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::table('lab_test_results', function (Blueprint $table) {
            $table->dropForeign(['finalized_by_staff_id']);
            $table->dropColumn(['recorded_at', 'finalized_by_staff_id', 'finalized_at']);
            $table->dateTime('completed_at', 6)->nullable(false)->change();
        });

        Schema::table('blood_components', function (Blueprint $table) {
            $table->dropColumn('expiry_rule_code');
        });
    }
};
