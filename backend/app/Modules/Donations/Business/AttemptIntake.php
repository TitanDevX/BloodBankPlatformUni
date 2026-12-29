<?php

namespace App\Modules\Donations\Business;

use App\Models\Donation;
use App\Models\DonorProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AttemptIntake
{
    public function register(Request $request, int $donorId): array
    {
        return DB::transaction(function () use ($request, $donorId) {
            $actor = app(IntakeAccess::class)->actor($request, 'attempts.register');
            // Match profile updates: lock actor first, then the shared donor row.
            $donor = DonorProfile::whereKey($donorId)->lockForUpdate()->firstOrFail();
            $existing = Donation::where('donor_profile_id', $donor->id)
                ->whereIn('status', ['Pending', 'Eligible', 'Collecting'])->lockForUpdate()->first();
            if ($existing) {
                if ($existing->blood_bank_id !== $actor->blood_bank_id) {
                    throw new ConflictHttpException('This donor already has an active attempt. Registration is unavailable.');
                }

                return [$existing, true];
            }
            $attempt = Donation::create(['donation_reference' => 'ATT-'.Str::upper((string) Str::ulid()),
                'donor_profile_id' => $donor->id, 'blood_bank_id' => $actor->blood_bank_id,
                'registered_by_staff_id' => $actor->staff_account_id, 'registered_at' => now(), 'status' => 'Pending']);

            return [$attempt, false];
        }, 3);
    }
}
