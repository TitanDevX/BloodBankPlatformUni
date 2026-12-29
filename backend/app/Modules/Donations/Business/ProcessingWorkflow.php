<?php

namespace App\Modules\Donations\Business;

use App\Models\Donation;
use App\Modules\Inventory\Business\StockEligibility;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ProcessingWorkflow
{
    public function save(Request $request, int $attemptId, array $data): Donation
    {
        try {
            return DB::transaction(function () use ($request, $attemptId, $data) {
                $access = app(IntakeAccess::class);
                $actor = $access->actor($request, 'processing.manage');
                $attempt = $access->attempt($actor, $attemptId, true);
                $unit = $attempt->bloodUnit()->lockForUpdate()->first();
                if (! $unit || $unit->collection_status !== 'Successful' || $attempt->status === 'Collection Failed') {
                    throw new ConflictHttpException('Only a successful collection can be processed.');
                }
                if ($unit->separation_outcome !== null) {
                    throw new ConflictHttpException('A separation outcome has already been recorded.');
                }
                if (! hash_equals((string) $unit->bag_reference, (string) $data['bag_reference'])) {
                    throw ValidationException::withMessages(['bag_reference' => 'Confirm the bag label before processing.']);
                }

                $successful = $data['outcome'] === 'successful';
                if (! $successful && trim($data['failure_reason'] ?? '') === '') {
                    throw ValidationException::withMessages(['failure_reason' => 'A reason is required when separation is unsuccessful.']);
                }
                if ($successful && count($data['components'] ?? []) < 1) {
                    throw ValidationException::withMessages(['components' => 'Add at least one component for successful separation.']);
                }

                $unit->update([
                    'separation_outcome' => $successful ? 'Successful' : 'Unsuccessful',
                    'separation_failure_reason' => $successful ? null : $data['failure_reason'],
                    'separated_by_staff_id' => $actor->staff_account_id,
                    'separated_at' => now()->utc(),
                ]);

                if (! $successful) {
                    $attempt->update(['status' => 'Separation Failed']);

                    return $attempt->fresh();
                }

                $lab = $attempt->laboratoryResult;
                $expiry = app(ComponentExpiry::class);
                foreach ($data['components'] as $component) {
                    $expiresAt = $expiry->expiry($component['component_type'], $component['expiry_profile'], $unit->completed_at);
                    $accepted = $component['processing_decision'] === 'accepted';
                    $attempt->components()->create([
                        'component_reference' => $component['component_reference'],
                        'blood_unit_id' => $unit->id,
                        'component_type' => $component['component_type'],
                        'volume_ml' => $component['volume_ml'],
                        'abo_group' => $lab?->abo_group,
                        'rh_factor' => $lab?->rh_factor,
                        'expires_at' => $expiresAt,
                        'expiry_rule_code' => $component['expiry_profile'],
                        'processing_decision' => $component['processing_decision'],
                        'processed_at' => now()->utc(),
                        'status' => $accepted ? 'Quarantined' : 'Rejected',
                        'created_at' => now()->utc(),
                    ]);
                }

                app(StockEligibility::class)->reevaluate($attempt->fresh());

                return $attempt->fresh();
            }, 3);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw new ConflictHttpException('A component reference is already recorded.');
            }
            throw $exception;
        }
    }
}
