<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_reference')->unique();
            $table->unsignedBigInteger('hospital_id');
            $table->string('patient_reference');
            $table->unsignedBigInteger('submitted_by_staff_id');
            $table->string('component_type');
            $table->string('abo_group');
            $table->string('rh_factor');
            $table->integer('quantity_units');
            $table->dateTime('needed_by_at', 6);
            $table->string('urgency');
            $table->string('delivery_location');
            $table->string('requester_contact');
            $table->string('status');
            $table->dateTime('submitted_at', 6);
            $table->unsignedBigInteger('addressed_bank_id');
            $table->dateTime('matched_at', 6);
            $table->string('matching_policy_version');
            $table->unsignedBigInteger('accepted_bank_id')->nullable();
            $table->unsignedBigInteger('accepted_by_staff_id')->nullable();
            $table->dateTime('accepted_at', 6)->nullable();
            $table->unsignedBigInteger('rejected_by_staff_id')->nullable();
            $table->dateTime('rejected_at', 6)->nullable();
            $table->string('rejection_reason')->nullable();
            $table->string('rejection_source')->nullable();
        });
        Schema::create('hospitals', function (Blueprint $table) {
            $table->id();
            $table->string('public_id')->unique();
            $table->string('display_name');
            $table->string('address');
            $table->string('contact_phone')->nullable();
            $table->string('contact_email')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('active');
        });
        Schema::create('blood_units', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('donation_id')->unique();
            $table->string('bag_reference')->nullable()->unique();
            $table->decimal('volume_ml', 12, 4)->nullable();
            $table->string('collection_status');
            $table->string('collection_fail_reason')->nullable();
            $table->unsignedBigInteger('started_by_staff_id');
            $table->dateTime('started_at', 6);
            $table->unsignedBigInteger('completed_by_staff_id')->nullable();
            $table->dateTime('completed_at', 6)->nullable();
            $table->dateTime('quarantined_at', 6)->nullable();
            $table->string('separation_outcome')->nullable();
            $table->string('separation_failure_reason')->nullable();
            $table->unsignedBigInteger('separated_by_staff_id')->nullable();
            $table->dateTime('separated_at', 6)->nullable();
        });
        Schema::create('request_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('request_id');
            $table->unsignedBigInteger('blood_component_id')->unique();
            $table->dateTime('allocated_at', 6);
        });
        Schema::create('component_disposals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('blood_component_id')->unique();
            $table->unsignedBigInteger('disposed_by_staff_id');
            $table->string('reason');
            $table->dateTime('disposed_at', 6);
        });
        Schema::create('blood_components', function (Blueprint $table) {
            $table->id();
            $table->string('component_reference')->unique();
            $table->unsignedBigInteger('donation_id');
            $table->unsignedBigInteger('blood_unit_id');
            $table->string('component_type');
            $table->decimal('volume_ml', 12, 4);
            $table->string('abo_group')->nullable();
            $table->string('rh_factor')->nullable();
            $table->dateTime('expires_at', 6);
            $table->string('processing_decision');
            $table->dateTime('processed_at', 6);
            $table->string('status');
            $table->dateTime('created_at', 6);
            $table->dateTime('released_at', 6)->nullable();
        });
        Schema::create('donor_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('donor_reference')->unique();
            $table->string('full_name');
            $table->date('date_of_birth');
            $table->string('national_id')->nullable()->unique();
            $table->string('phone');
            $table->string('address')->nullable();
            $table->dateTime('created_at', 6);
        });
        Schema::create('staff_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password_hash');
            $table->boolean('active');
            $table->dateTime('created_at', 6);
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('display_name');
            $table->string('scope');
        });
        Schema::create('staff_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('staff_account_id');
            $table->unsignedBigInteger('role_id');
            $table->string('scope');
            $table->unsignedBigInteger('blood_bank_id')->nullable();
            $table->unsignedBigInteger('hospital_id')->nullable();
            $table->unsignedBigInteger('assigned_by_staff_id');
            $table->dateTime('assigned_at', 6);
            $table->unsignedBigInteger('removed_by_staff_id')->nullable();
            $table->dateTime('removed_at', 6)->nullable();
        });
        Schema::create('donations', function (Blueprint $table) {
            $table->id();
            $table->string('donation_reference')->unique();
            $table->unsignedBigInteger('donor_profile_id');
            $table->unsignedBigInteger('blood_bank_id');
            $table->unsignedBigInteger('registered_by_staff_id');
            $table->string('status');
            $table->dateTime('registered_at', 6);
        });
        Schema::create('blood_banks', function (Blueprint $table) {
            $table->id();
            $table->string('public_id')->unique();
            $table->string('display_name');
            $table->string('address');
            $table->string('contact_phone')->nullable();
            $table->string('contact_email')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('active');
        });
        Schema::create('lab_test_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('donation_id')->unique();
            $table->json('results');
            $table->string('status');
            $table->boolean('requires_follow_up');
            $table->string('follow_up_reason')->nullable();
            $table->string('abo_group')->nullable();
            $table->string('rh_factor')->nullable();
            $table->string('failure_reason')->nullable();
            $table->unsignedBigInteger('recorded_by_staff_id');
            $table->dateTime('completed_at', 6);
        });
        Schema::create('assessment_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('donation_id')->unique();
            $table->json('answers');
            $table->decimal('weight_kg', 12, 4);
            $table->decimal('hemoglobin_g_dl', 12, 4);
            $table->integer('systolic_bp_mmhg');
            $table->integer('diastolic_bp_mmhg');
            $table->integer('pulse_bpm');
            $table->decimal('temperature_c', 12, 4);
            $table->string('final_decision');
            $table->string('deferral_type')->nullable();
            $table->string('deferral_reason')->nullable();
            $table->date('deferral_until')->nullable();
            $table->unsignedBigInteger('assessed_by_staff_id');
            $table->dateTime('assessed_at', 6);
        });
        Schema::create('forecast_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('blood_bank_id');
            $table->unsignedBigInteger('requested_by_staff_id');
            $table->string('status');
            $table->string('idempotency_key');
            $table->string('input_fingerprint');
            $table->dateTime('requested_at', 6);
            $table->dateTime('started_at', 6)->nullable();
            $table->dateTime('completed_at', 6)->nullable();
            $table->dateTime('as_of', 6);
            $table->string('timezone');
            $table->date('history_start')->nullable();
            $table->date('history_end');
            $table->date('data_complete_through')->nullable();
            $table->date('forecast_start');
            $table->integer('horizon_days');
            $table->string('target_definition_version');
            $table->string('dataset_version')->nullable();
            $table->string('feature_version');
            $table->string('attribution_version');
            $table->string('model_version');
            $table->string('model_artifact_reference');
            $table->string('model_checksum');
            $table->string('snapshot_reference')->nullable();
            $table->string('snapshot_checksum')->nullable();
            $table->string('evaluation_report_reference')->nullable();
            $table->json('parameters');
            $table->json('result_manifest');
            $table->json('coverage');
            $table->json('quality_flags');
            $table->string('error_code')->nullable();
            $table->string('error_message')->nullable();
        });
        Schema::create('demand_forecasts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('forecast_run_id');
            $table->string('component_type');
            $table->string('abo_group');
            $table->string('rh_factor');
            $table->date('forecast_date');
            $table->decimal('predicted_units', 12, 4);
            $table->decimal('p10_units', 12, 4)->nullable();
            $table->decimal('p50_units', 12, 4)->nullable();
            $table->decimal('p90_units', 12, 4)->nullable();
            $table->string('method');
            $table->string('result_status');
            $table->string('reason_code')->nullable();
            $table->json('quality_flags');
            $table->dateTime('generated_at', 6);
        });
        Schema::table('requests', function (Blueprint $table) {
            $table->foreign('hospital_id')->references('id')->on('hospitals')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('submitted_by_staff_id')->references('id')->on('staff_accounts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('addressed_bank_id')->references('id')->on('blood_banks')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('accepted_bank_id')->references('id')->on('blood_banks')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('accepted_by_staff_id')->references('id')->on('staff_accounts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('rejected_by_staff_id')->references('id')->on('staff_accounts')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('blood_units', function (Blueprint $table) {
            $table->foreign('donation_id')->references('id')->on('donations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('started_by_staff_id')->references('id')->on('staff_accounts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('completed_by_staff_id')->references('id')->on('staff_accounts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('separated_by_staff_id')->references('id')->on('staff_accounts')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('request_allocations', function (Blueprint $table) {
            $table->foreign('request_id')->references('id')->on('requests')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('blood_component_id')->references('id')->on('blood_components')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('component_disposals', function (Blueprint $table) {
            $table->foreign('blood_component_id')->references('id')->on('blood_components')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('disposed_by_staff_id')->references('id')->on('staff_accounts')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('blood_components', function (Blueprint $table) {
            $table->foreign('donation_id')->references('id')->on('donations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('blood_unit_id')->references('id')->on('blood_units')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('staff_assignments', function (Blueprint $table) {
            $table->foreign('staff_account_id')->references('id')->on('staff_accounts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('role_id')->references('id')->on('roles')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('blood_bank_id')->references('id')->on('blood_banks')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('hospital_id')->references('id')->on('hospitals')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('assigned_by_staff_id')->references('id')->on('staff_accounts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('removed_by_staff_id')->references('id')->on('staff_accounts')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('donations', function (Blueprint $table) {
            $table->foreign('donor_profile_id')->references('id')->on('donor_profiles')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('blood_bank_id')->references('id')->on('blood_banks')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('registered_by_staff_id')->references('id')->on('staff_accounts')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('lab_test_results', function (Blueprint $table) {
            $table->foreign('donation_id')->references('id')->on('donations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('recorded_by_staff_id')->references('id')->on('staff_accounts')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('assessment_results', function (Blueprint $table) {
            $table->foreign('donation_id')->references('id')->on('donations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('assessed_by_staff_id')->references('id')->on('staff_accounts')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('forecast_runs', function (Blueprint $table) {
            $table->foreign('blood_bank_id')->references('id')->on('blood_banks')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('requested_by_staff_id')->references('id')->on('staff_accounts')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('demand_forecasts', function (Blueprint $table) {
            $table->foreign('forecast_run_id')->references('id')->on('forecast_runs')->restrictOnDelete()->restrictOnUpdate();
        });
        Schema::table('roles', fn (Blueprint $table) => $table->unique(['id', 'scope']));
        Schema::table('staff_assignments', fn (Blueprint $table) => $table->foreign(['role_id', 'scope'])->references(['id', 'scope'])->on('roles')->restrictOnDelete());
        Schema::table('blood_units', fn (Blueprint $table) => $table->unique(['id', 'donation_id']));
        Schema::table('blood_components', fn (Blueprint $table) => $table->foreign(['blood_unit_id', 'donation_id'])->references(['id', 'donation_id'])->on('blood_units')->restrictOnDelete());
        Schema::table('forecast_runs', fn (Blueprint $table) => $table->unique(['blood_bank_id', 'requested_by_staff_id', 'idempotency_key'], 'forecast_run_idempotency_unique'));
        Schema::table('demand_forecasts', fn (Blueprint $table) => $table->unique(['forecast_run_id', 'component_type', 'abo_group', 'rh_factor', 'forecast_date'], 'forecast_point_unique'));
        $checks = [
            'roles' => ["scope IN ('system','bank','hospital')"],
            'staff_assignments' => ["(scope='system' AND blood_bank_id IS NULL AND hospital_id IS NULL) OR (scope='bank' AND blood_bank_id IS NOT NULL AND hospital_id IS NULL) OR (scope='hospital' AND blood_bank_id IS NULL AND hospital_id IS NOT NULL)", '(removed_at IS NULL AND removed_by_staff_id IS NULL) OR (removed_at IS NOT NULL AND removed_by_staff_id IS NOT NULL)'],
            'requests' => ['quantity_units > 0', "status IN ('Pending','Accepted','Rejected')", "(status='Pending' AND accepted_bank_id IS NULL AND accepted_by_staff_id IS NULL AND accepted_at IS NULL AND rejected_by_staff_id IS NULL AND rejected_at IS NULL AND rejection_reason IS NULL AND rejection_source IS NULL) OR (status='Accepted' AND accepted_bank_id=addressed_bank_id AND accepted_bank_id IS NOT NULL AND accepted_by_staff_id IS NOT NULL AND accepted_at IS NOT NULL AND rejected_by_staff_id IS NULL AND rejected_at IS NULL AND rejection_reason IS NULL AND rejection_source IS NULL) OR (status='Rejected' AND accepted_bank_id IS NULL AND accepted_by_staff_id IS NULL AND accepted_at IS NULL AND rejected_at IS NOT NULL AND rejection_reason IS NOT NULL AND rejection_source IS NOT NULL AND ((rejection_source='manual' AND rejected_by_staff_id IS NOT NULL) OR (rejection_source='automatic' AND rejected_by_staff_id IS NULL)))"],
            'assessment_results' => ["(final_decision='Eligible' AND deferral_type IS NULL AND deferral_reason IS NULL AND deferral_until IS NULL) OR (final_decision='Deferred' AND deferral_reason IS NOT NULL AND deferral_type IS NOT NULL AND ((deferral_type='temporary' AND deferral_until IS NOT NULL) OR (deferral_type='permanent' AND deferral_until IS NULL)))"],
            'forecast_runs' => ["status IN ('queued','running','succeeded','partial','failed')", 'horizon_days > 0', "status NOT IN ('succeeded','partial') OR (history_start IS NOT NULL AND data_complete_through IS NOT NULL AND dataset_version IS NOT NULL AND snapshot_reference IS NOT NULL AND snapshot_checksum IS NOT NULL AND completed_at IS NOT NULL)"],
            'demand_forecasts' => ['predicted_units >= 0', "result_status IN ('ok','fallback')", '(p10_units IS NULL AND p50_units IS NULL AND p90_units IS NULL) OR (p10_units IS NOT NULL AND p50_units IS NOT NULL AND p90_units IS NOT NULL AND p10_units>=0 AND p10_units<=p50_units AND p50_units<=p90_units)'],
        ];
        foreach ($checks as $name => $rules) {
            foreach ($rules as $index => $rule) {
                DB::statement("ALTER TABLE `$name` ADD CONSTRAINT `ck_{$name}_{$index}` CHECK ($rule)");
            }
        }
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            Schema::dropIfExists('demand_forecasts');
            Schema::dropIfExists('forecast_runs');
            Schema::dropIfExists('assessment_results');
            Schema::dropIfExists('lab_test_results');
            Schema::dropIfExists('blood_banks');
            Schema::dropIfExists('donations');
            Schema::dropIfExists('staff_assignments');
            Schema::dropIfExists('roles');
            Schema::dropIfExists('staff_accounts');
            Schema::dropIfExists('donor_profiles');
            Schema::dropIfExists('blood_components');
            Schema::dropIfExists('component_disposals');
            Schema::dropIfExists('request_allocations');
            Schema::dropIfExists('blood_units');
            Schema::dropIfExists('hospitals');
            Schema::dropIfExists('requests');
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
};
