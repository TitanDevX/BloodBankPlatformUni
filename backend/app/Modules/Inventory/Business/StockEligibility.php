<?php

namespace App\Modules\Inventory\Business;

use App\Models\BloodComponent;
use App\Models\Donation;
use App\Modules\Inventory\DataAccess\ComponentQueries;
use Illuminate\Database\Eloquent\Builder;

class StockEligibility
{
    public function __construct(private readonly ComponentQueries $components) {}

    public function eligibleQuery(?string $expiryAfter = null): Builder
    {
        return $this->components->eligibleQuery($expiryAfter);
    }

    public function isEligible(BloodComponent $component): bool
    {
        return $this->eligibleQuery()->whereKey($component->id)->exists();
    }

    public function reevaluate(Donation $donation): void
    {
        $donation->load(['bloodUnit', 'laboratoryResult', 'components']);
        $unit = $donation->bloodUnit;
        $lab = $donation->laboratoryResult;
        if (! $unit || $unit->collection_status !== 'Successful' || $unit->separation_outcome !== 'Successful'
            || ! $lab || $lab->status !== 'Passed' || ! $lab->finalized_at) {
            return;
        }

        $available = false;
        foreach ($donation->components as $component) {
            if ($component->processing_decision !== 'accepted') {
                continue;
            }
            if ($component->expires_at->lessThanOrEqualTo(now()->utc())) {
                continue;
            }
            if ($component->status === 'Available' && $component->released_at) {
                $available = true;

                continue;
            }
            if (! in_array($component->status, ['Quarantined', 'Available'], true)) {
                continue;
            }

            $component->update([
                'abo_group' => $lab->abo_group,
                'rh_factor' => $lab->rh_factor,
                'status' => 'Available',
                'released_at' => $component->released_at ?? now()->utc(),
            ]);
            $available = true;
        }

        if ($available) {
            $donation->update(['status' => 'Released']);
        }
    }
}
