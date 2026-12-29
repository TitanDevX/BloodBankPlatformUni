<?php

namespace App\Modules\Donations\Business;

use App\Models\BloodUnit;
use App\Models\Donation;
use App\Models\DonationSample;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CollectionWorkflow
{
    public function start(Request $request, int $attemptId, array $data): Donation
    {
        try {
            return DB::transaction(function () use ($request, $attemptId, $data) {
                $access = app(IntakeAccess::class);
                $actor = $access->actor($request, 'collection.manage');
                $attempt = $access->attempt($actor, $attemptId, true);
                if ($attempt->status !== 'Eligible' || $attempt->assessment()->value('final_decision') !== 'Eligible') {
                    throw new ConflictHttpException('This visit is not eligible to start collection.');
                }
                if ((float) $attempt->assessment()->value('weight_kg') < 45) {
                    throw ValidationException::withMessages(['weight_kg' => 'Whole-blood collection is not available below 45 kg under the current donor-volume standard.']);
                }
                if ($attempt->bloodUnit()->exists()) {
                    throw new ConflictHttpException('Collection has already started for this visit.');
                }
                if (! hash_equals($attempt->donorProfile()->value('donor_reference'), $data['donor_reference'])) {
                    throw ValidationException::withMessages(['donor_reference' => 'Confirm the donor reference before starting collection.']);
                }
                app(CollectionLabels::class)->validate($attempt, $data['bag_reference'], $data['samples']);
                if (BloodUnit::where('bag_reference', $data['bag_reference'])->exists()) {
                    throw new ConflictHttpException('This bag label is already recorded.');
                }
                foreach ($data['samples'] as $sampleReference) {
                    if (DonationSample::where('blood_bank_id', $actor->blood_bank_id)->where('sample_reference', $sampleReference)->exists()) {
                        throw new ConflictHttpException('One or more sample labels are already recorded at this bank.');
                    }
                }

                $unit = BloodUnit::create(['donation_id' => $attempt->id,
                    'bag_reference' => $data['bag_reference'], 'collection_status' => 'Started',
                    'started_by_staff_id' => $actor->staff_account_id, 'started_at' => now()]);
                foreach ($data['samples'] as $sampleReference) {
                    $unit->samples()->create(['donation_id' => $attempt->id, 'blood_bank_id' => $actor->blood_bank_id,
                        'sample_reference' => $sampleReference, 'recorded_by_staff_id' => $actor->staff_account_id, 'recorded_at' => now()]);
                }
                $attempt->update(['status' => 'Collecting']);

                return $attempt->fresh();
            }, 3);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw new ConflictHttpException('A bag or sample label is already recorded.');
            }
            throw $exception;
        }
    }

    public function finish(Request $request, int $attemptId, array $data): Donation
    {
        return DB::transaction(function () use ($request, $attemptId, $data) {
            $access = app(IntakeAccess::class);
            $actor = $access->actor($request, 'collection.manage');
            $attempt = $access->attempt($actor, $attemptId, true);
            $unit = $attempt->bloodUnit()->lockForUpdate()->first();
            if ($attempt->status !== 'Collecting' || ! $unit || $unit->collection_status !== 'Started') {
                throw new ConflictHttpException('This visit is not open for a collection outcome.');
            }
            if ($data['outcome'] === 'unsuccessful' && trim($data['failure_reason']) === '') {
                throw ValidationException::withMessages(['failure_reason' => 'A reason is required when collection is unsuccessful.']);
            }
            if ($data['outcome'] === 'successful') {
                $weightKg = (float) $attempt->assessment()->value('weight_kg');
                $volumeMl = (float) $data['volume_ml'];

                if ($weightKg >= 45 && $weightKg < 50 && ($volumeMl < 315 || $volumeMl > 385)) {
                    throw ValidationException::withMessages(['volume_ml' => 'For donors weighing 45 to under 50 kg, successful collection volume must be between 315 and 385 mL.']);
                }
                if ($weightKg < 45) {
                    throw ValidationException::withMessages(['volume_ml' => 'Whole-blood collection is not available below 45 kg under the current donor-volume standard.']);
                }
                if ($weightKg >= 50 && ($volumeMl < 405 || $volumeMl > 495)) {
                    throw ValidationException::withMessages(['volume_ml' => 'For donors weighing at least 50 kg, successful collection volume must be between 405 and 495 mL.']);
                }
            }

            $successful = $data['outcome'] === 'successful';
            $unit->update(['volume_ml' => $data['volume_ml'],
                'collection_status' => $successful ? 'Successful' : 'Unsuccessful',
                'collection_fail_reason' => $successful ? null : $data['failure_reason'],
                'completed_by_staff_id' => $actor->staff_account_id, 'completed_at' => now(),
                'quarantined_at' => $successful ? now() : null]);
            $attempt->update(['status' => $successful ? 'Quarantined' : 'Collection Failed']);

            return $attempt->fresh();
        }, 3);
    }
}
