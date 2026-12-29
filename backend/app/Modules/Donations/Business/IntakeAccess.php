<?php

namespace App\Modules\Donations\Business;

use App\Models\Donation;
use App\Models\StaffAssignment;
use App\Modules\Accounts\Business\AccessPolicy;
use App\Modules\Accounts\DataAccess\StaffQueries;
use App\Modules\Donations\DataAccess\AttemptQueries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IntakeAccess
{
    public function __construct(private readonly StaffQueries $staff, private readonly AttemptQueries $attempts) {}

    public function actor(Request $request, string $permission): StaffAssignment
    {
        $actor = app(AccessPolicy::class)->context($request, $permission);
        abort_unless($actor->scope === 'bank' && $actor->blood_bank_id, 403);
        if (DB::transactionLevel() > 0) {
            $user = $this->staff->lockAccount($actor->staff_account_id);
            $current = $this->staff->lockAssignment($actor->id);
            abort_unless($user?->active && $current && $current->removed_at === null, 403);
            // Reload current assignment/organization after obtaining its lock.
            $actor = app(AccessPolicy::class)->context($request, $permission);
        }

        return $actor;
    }

    public function attempt(StaffAssignment $actor, int $id, bool $lock = false): Donation
    {
        return $this->attempts->find($actor->blood_bank_id, $id, $lock);
    }

    public function detail(Donation $attempt, bool $includeCollectionRecords = false, bool $includeLaboratoryDetails = false): array
    {
        $attempt->load(['donorProfile', 'assessment']);
        if ($includeCollectionRecords) {
            $attempt->load(['bloodUnit.samples', 'components']);
        }

        if ($includeLaboratoryDetails) {
            $attempt->load('laboratoryResult.samples');
        }

        return [
            'id' => $attempt->id, 'donation_reference' => $attempt->donation_reference,
            'donor_profile_id' => $attempt->donor_profile_id, 'blood_bank_id' => $attempt->blood_bank_id,
            'status' => $attempt->status, 'registered_at' => $attempt->registered_at,
            'donor' => $attempt->donorProfile->only(['id', 'donor_reference', 'full_name', 'date_of_birth', 'phone']),
            'assessment' => $attempt->assessment,
            'blood_unit' => $includeCollectionRecords && $attempt->bloodUnit ? [
                'id' => $attempt->bloodUnit->id,
                'bag_reference' => $attempt->bloodUnit->bag_reference,
                'volume_ml' => $attempt->bloodUnit->volume_ml,
                'collection_status' => $attempt->bloodUnit->collection_status,
                'collection_fail_reason' => $attempt->bloodUnit->collection_fail_reason,
                'started_at' => $attempt->bloodUnit->started_at,
                'completed_at' => $attempt->bloodUnit->completed_at,
                'quarantined_at' => $attempt->bloodUnit->quarantined_at,
                'separation_outcome' => $attempt->bloodUnit->separation_outcome,
                'separation_failure_reason' => $attempt->bloodUnit->separation_failure_reason,
                'separated_at' => $attempt->bloodUnit->separated_at,
                'samples' => $attempt->bloodUnit->samples->map(fn ($sample) => [
                    'id' => $sample->id, 'sample_reference' => $sample->sample_reference,
                ])->values(),
                'components' => $attempt->components->map(fn ($component) => $component->only([
                    'id', 'component_reference', 'component_type', 'volume_ml', 'abo_group', 'rh_factor',
                    'expires_at', 'expiry_rule_code', 'processing_decision', 'processed_at', 'status', 'released_at',
                ]))->values(),
            ] : null,
            'laboratory_result' => $includeLaboratoryDetails && $attempt->laboratoryResult ? [
                'id' => $attempt->laboratoryResult->id,
                'results' => $attempt->laboratoryResult->results,
                'status' => $attempt->laboratoryResult->status,
                'requires_follow_up' => $attempt->laboratoryResult->requires_follow_up,
                'follow_up_reason' => $attempt->laboratoryResult->follow_up_reason,
                'abo_group' => $attempt->laboratoryResult->abo_group,
                'rh_factor' => $attempt->laboratoryResult->rh_factor,
                'failure_reason' => $attempt->laboratoryResult->failure_reason,
                'recorded_at' => $attempt->laboratoryResult->recorded_at,
                'finalized_at' => $attempt->laboratoryResult->finalized_at,
                'samples' => $attempt->laboratoryResult->samples->map(fn ($sample) => [
                    'id' => $sample->id, 'sample_reference' => $sample->sample_reference,
                ])->values(),
            ] : null,
        ];
    }
}
