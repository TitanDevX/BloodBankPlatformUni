<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('donation_samples', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('donation_id');
            $table->unsignedBigInteger('blood_unit_id');
            $table->unsignedBigInteger('blood_bank_id');
            $table->string('sample_reference');
            $table->unsignedBigInteger('recorded_by_staff_id');
            $table->dateTime('recorded_at', 6);
            $table->unique(['blood_bank_id', 'sample_reference']);
            $table->unique(['id', 'donation_id']);
            $table->index(['blood_unit_id', 'donation_id']);
        });

        Schema::table('lab_test_results', function (Blueprint $table) {
            $table->unique(['id', 'donation_id']);
        });
        Schema::table('donations', function (Blueprint $table) {
            $table->unique(['id', 'blood_bank_id']);
        });

        Schema::create('lab_test_result_samples', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lab_test_result_id');
            $table->unsignedBigInteger('donation_sample_id');
            $table->unsignedBigInteger('donation_id');
            $table->unique(['lab_test_result_id', 'donation_sample_id'], 'lab_result_sample_unique');
            $table->foreign(['lab_test_result_id', 'donation_id'])->references(['id', 'donation_id'])->on('lab_test_results')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['donation_sample_id', 'donation_id'])->references(['id', 'donation_id'])->on('donation_samples')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::table('donation_samples', function (Blueprint $table) {
            $table->foreign(['blood_unit_id', 'donation_id'])->references(['id', 'donation_id'])->on('blood_units')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['donation_id', 'blood_bank_id'])->references(['id', 'blood_bank_id'])->on('donations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('recorded_by_staff_id')->references('id')->on('staff_accounts')->restrictOnDelete()->restrictOnUpdate();
        });

    }

    public function down(): void
    {
        Schema::table('donation_samples', function (Blueprint $table) {
            $table->dropForeign(['blood_unit_id', 'donation_id']);
            $table->dropForeign(['donation_id', 'blood_bank_id']);
            $table->dropForeign(['recorded_by_staff_id']);
        });
        Schema::dropIfExists('lab_test_result_samples');
        Schema::dropIfExists('donation_samples');
        Schema::table('lab_test_results', function (Blueprint $table) {
            $table->dropUnique(['id', 'donation_id']);
        });
        Schema::table('donations', function (Blueprint $table) {
            $table->dropUnique(['id', 'blood_bank_id']);
        });
    }
};
