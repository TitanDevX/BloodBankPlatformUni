<?php

namespace App\Modules\Requests\DataAccess;

use App\Models\Request as BloodRequest;
use App\Models\RequestAllocation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class RequestStore
{
    public function list(string $scopeColumn, int $scopeId, int $page, int $perPage, ?string $status): LengthAwarePaginator
    {
        $query = BloodRequest::where($scopeColumn, $scopeId);
        if ($status !== null) {
            $query->where('status', $status);
        }

        return $query->orderByDesc('submitted_at')->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page);
    }

    public function findSubmission(int $hospitalId, int $staffId, string $key): ?BloodRequest
    {
        return BloodRequest::where('hospital_id', $hospitalId)->where('submitted_by_staff_id', $staffId)
            ->where('submission_idempotency_key', $key)->first();
    }

    public function lockAddressed(int $id, int $bankId): BloodRequest
    {
        return BloodRequest::whereKey($id)->where('addressed_bank_id', $bankId)->lockForUpdate()->firstOrFail();
    }

    public function lockSimilarPending(BloodRequest $accepted, int $bankId): Collection
    {
        return BloodRequest::where('status', 'Pending')->where('addressed_bank_id', $bankId)
            ->where('component_type', $accepted->component_type)->where('abo_group', $accepted->abo_group)
            ->where('rh_factor', $accepted->rh_factor)->where('quantity_units', $accepted->quantity_units)
            ->orderBy('submitted_at')->orderBy('id')->lockForUpdate()->get();
    }

    public function create(array $attributes): BloodRequest
    {
        return BloodRequest::create($attributes);
    }

    public function allocate(array $attributes): void
    {
        RequestAllocation::create($attributes);
    }
}
