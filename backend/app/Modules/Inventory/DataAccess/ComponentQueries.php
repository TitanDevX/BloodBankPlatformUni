<?php

namespace App\Modules\Inventory\DataAccess;

use App\Models\BloodComponent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ComponentQueries
{
    public function eligibleQuery(?string $expiryAfter = null): Builder
    {
        $query = BloodComponent::query()
            ->where('blood_components.status', 'Available')
            ->where('blood_components.processing_decision', 'accepted')
            ->whereHas('donation', fn (Builder $donation) => $donation
                ->where('status', 'Released')
                ->whereHas('bloodUnit', fn (Builder $unit) => $unit
                    ->where('collection_status', 'Successful')
                    ->where('separation_outcome', 'Successful'))
                ->whereHas('laboratoryResult', fn (Builder $lab) => $lab
                    ->where('status', 'Passed')
                    ->whereNotNull('finalized_at')))
            ->whereDoesntHave('allocation')
            ->whereDoesntHave('disposal');

        return $query->where('blood_components.expires_at', '>', $expiryAfter ?? now()->utc()->format('Y-m-d H:i:s.u'));
    }

    public function inventory(int $bankId, array $filters): LengthAwarePaginator
    {
        $cutoff = DB::scalar('SELECT UTC_TIMESTAMP(6)');
        $eligible = $this->eligibleQuery($cutoff)->select('blood_components.id');
        $query = BloodComponent::query()
            ->select(['id', 'component_reference', 'component_type', 'abo_group', 'rh_factor', 'volume_ml', 'status', 'expires_at'])
            ->selectRaw('blood_components.id IN ('.$eligible->toSql().') AS allocatable', $eligible->getBindings())
            ->whereHas('donation', fn ($donation) => $donation->where('blood_bank_id', $bankId));

        foreach (['component_type', 'abo_group', 'rh_factor'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['reference'])) {
            $query->where('component_reference', $filters['reference']);
        }
        if (isset($filters['availability'])) {
            $query->whereIn('blood_components.id', $eligible, not: $filters['availability'] === 'unavailable');
        }

        return $query->orderBy('expires_at')->orderBy('id')->paginate(25, page: $filters['page'] ?? 1);
    }

    public function expiryNotices(int $bankId, string $kind, int $page): LengthAwarePaginator
    {
        $now = DB::selectOne('SELECT UTC_TIMESTAMP(6) AS cutoff')->cutoff;

        $rejected = $kind === 'rejected';

        return BloodComponent::query()
            ->whereHas('donation', fn ($donation) => $donation->where('blood_bank_id', $bankId))
            ->whereDoesntHave('disposal')
            ->whereDoesntHave('allocation')
            ->where('status', '!=', 'Allocated')
            ->when($rejected,
                fn ($query) => $query->where(fn ($query) => $query->where('status', 'Rejected')->orWhere('processing_decision', 'rejected')),
                fn ($query) => $query->where('expires_at', '>=', '1000-01-01 00:00:00')->where('expires_at', '<=', $now))
            ->orderBy('expires_at')->orderBy('id')
            ->paginate(25, ['id', 'component_reference', 'component_type', 'expires_at'], 'page', $page);
    }
}
