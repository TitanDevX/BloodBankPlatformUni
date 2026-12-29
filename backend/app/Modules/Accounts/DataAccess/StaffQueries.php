<?php

namespace App\Modules\Accounts\DataAccess;

use App\Models\StaffAccount;
use App\Models\StaffAssignment;
use Illuminate\Pagination\LengthAwarePaginator;

class StaffQueries
{
    public function list(bool $network, ?int $bankId, int $perPage): LengthAwarePaginator
    {
        $query = StaffAccount::query();
        if (! $network) {
            $query->whereHas('assignments', fn ($q) => $q->where('blood_bank_id', $bankId));
        }

        return $query->orderBy('name')->paginate($perPage);
    }

    public function lockAccount(int $id): ?StaffAccount
    {
        return StaffAccount::whereKey($id)->lockForUpdate()->first();
    }

    public function lockAssignment(int $id): ?StaffAssignment
    {
        return StaffAssignment::whereKey($id)->lockForUpdate()->first();
    }
}
