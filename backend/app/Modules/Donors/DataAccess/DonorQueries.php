<?php

namespace App\Modules\Donors\DataAccess;

use App\Models\DonorProfile;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class DonorQueries
{
    public function search(string $search, int $perPage): LengthAwarePaginator
    {
        $term = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
        $query = DonorProfile::where(function ($query) use ($search, $term) {
            $query->where('donor_reference', $search)->orWhere('national_id', $search)
                ->orWhereRaw("full_name LIKE ? ESCAPE '!'", ['%'.$term.'%'])
                ->orWhereRaw("phone LIKE ? ESCAPE '!'", ['%'.$term.'%']);
        });

        return $query->orderBy('full_name')->orderBy('id')->paginate($perPage);
    }

    public function find(int $id): DonorProfile
    {
        return DonorProfile::findOrFail($id);
    }

    public function attempts(DonorProfile $donor, int $bankId): Collection
    {
        return $donor->donations()->where('blood_bank_id', $bankId)->orderByDesc('registered_at')->get();
    }

    public function byNationalId(string $nationalId): ?DonorProfile
    {
        return DonorProfile::where('national_id', $nationalId)->first();
    }

    public function lockByNationalId(string $nationalId): DonorProfile
    {
        return DonorProfile::where('national_id', $nationalId)->lockForUpdate()->firstOrFail();
    }

    public function create(array $attributes): DonorProfile
    {
        return DonorProfile::create($attributes);
    }

    public function update(int $id, array $attributes): DonorProfile
    {
        $donor = DonorProfile::whereKey($id)->lockForUpdate()->firstOrFail();
        $donor->update($attributes);

        return $donor;
    }
}
