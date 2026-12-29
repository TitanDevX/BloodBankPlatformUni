<?php

namespace App\Modules\Donations\Business;

use App\Models\Donation;
use App\Modules\Inventory\Business\StockEligibility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class LaboratoryWorkflow
{
    private const REQUIRED_TESTS = ['hiv', 'hbv', 'hcv', 'syphilis'];

    public function record(Request $request, int $attemptId, array $data): Donation
    {
        return DB::transaction(function () use ($request, $attemptId, $data) {
            $access = app(IntakeAccess::class);
            $actor = $access->actor($request, 'laboratory.record');
            $attempt = $access->attempt($actor, $attemptId, true);
            $unit = $attempt->bloodUnit()->lockForUpdate()->first();
            if (! $unit || $unit->collection_status !== 'Successful') {
                throw new ConflictHttpException('Laboratory results require a successful collection.');
            }
            $references = $unit->samples()->orderBy('id')->pluck('sample_reference')->all();
            $submitted = $data['sample_references'];
            sort($references);
            sort($submitted);
            if ($references !== $submitted) {
                throw ValidationException::withMessages(['sample_references' => 'The recorded samples must match this donation.']);
            }
            if ($attempt->laboratoryResult()->exists()) {
                throw new ConflictHttpException('Laboratory results have already been recorded for this donation.');
            }

            $result = $attempt->laboratoryResult()->create([
                'results' => $data['results'],
                'status' => 'Pending',
                'requires_follow_up' => false,
                'follow_up_reason' => null,
                'abo_group' => $data['abo_group'],
                'rh_factor' => $data['rh_factor'],
                'failure_reason' => null,
                'recorded_by_staff_id' => $actor->staff_account_id,
                'recorded_at' => now()->utc(),
                'finalized_by_staff_id' => null,
                'finalized_at' => null,
                'completed_at' => null,
            ]);
            $result->samples()->sync($unit->samples()->pluck('id')->mapWithKeys(fn ($id) => [$id => ['donation_id' => $attempt->id]])->all());

            return $attempt->fresh();
        }, 3);
    }

    public function finalize(Request $request, int $attemptId, array $data): Donation
    {
        return DB::transaction(function () use ($request, $attemptId, $data) {
            $access = app(IntakeAccess::class);
            $actor = $access->actor($request, 'laboratory.finalize');
            $attempt = $access->attempt($actor, $attemptId, true);
            $result = $attempt->laboratoryResult()->lockForUpdate()->first();
            if (! $result || $result->status !== 'Pending') {
                throw new ConflictHttpException('There is no pending laboratory result to finalize.');
            }
            $positive = collect(self::REQUIRED_TESTS)->contains(fn ($name) => $result->results[$name] !== 'negative');
            if ($positive && trim($data['failure_reason'] ?? '') === '') {
                throw ValidationException::withMessages(['failure_reason' => 'A reason is required when any screening result is reactive or inconclusive.']);
            }

            $result->update([
                'status' => $positive ? 'Failed' : 'Passed',
                'requires_follow_up' => $positive,
                'follow_up_reason' => $positive ? $data['failure_reason'] : null,
                'failure_reason' => $positive ? $data['failure_reason'] : null,
                'finalized_by_staff_id' => $actor->staff_account_id,
                'finalized_at' => now()->utc(),
                'completed_at' => now()->utc(),
            ]);
            app(StockEligibility::class)->reevaluate($attempt->fresh());

            return $attempt->fresh();
        }, 3);
    }
}
