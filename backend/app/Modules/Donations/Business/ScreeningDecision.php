<?php

namespace App\Modules\Donations\Business;

use App\Models\AssessmentResult;
use App\Models\Donation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ScreeningDecision
{
    public function record(Request $request, int $attemptId, array $data): Donation
    {
        return DB::transaction(function () use ($request, $attemptId, $data) {
            $access = app(IntakeAccess::class);
            $actor = $access->actor($request, 'screening.manage');
            $attempt = $access->attempt($actor, $attemptId, true);
            if ($attempt->status !== 'Pending' || $attempt->assessment()->exists()) {
                throw new ConflictHttpException('This attempt no longer permits an eligibility decision.');
            }
            AssessmentResult::create($data + ['donation_id' => $attempt->id,
                'assessed_by_staff_id' => $actor->staff_account_id, 'assessed_at' => now()]);
            $attempt->update(['status' => $data['final_decision'] === 'Eligible' ? 'Eligible' : 'assessment_deferred']);

            return $attempt;
        }, 3);
    }
}
