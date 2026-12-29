<?php

namespace App\Modules\Inventory\DataAccess;

use App\Models\BloodBank;
use App\Models\BloodComponent;
use App\Models\ComponentDisposal;
use Carbon\CarbonImmutable;

class DisposalStore
{
    public function lockComponent(int $id, int $bankId): BloodComponent
    {
        BloodBank::whereKey($bankId)->lockForUpdate()->firstOrFail();

        return BloodComponent::whereKey($id)
            ->whereHas('donation', fn ($donation) => $donation->where('blood_bank_id', $bankId))
            ->lockForUpdate()->firstOrFail();
    }

    public function record(BloodComponent $component, int $staffId, CarbonImmutable $disposedAt, string $reason): ComponentDisposal
    {
        $record = ComponentDisposal::create([
            'blood_component_id' => $component->id,
            'disposed_by_staff_id' => $staffId,
            'disposed_at' => $disposedAt,
            'reason' => $reason,
        ]);
        $component->update(['status' => 'Disposed']);

        return $record;
    }
}
