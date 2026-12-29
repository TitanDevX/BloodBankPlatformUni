<?php

namespace App\Modules\Donations\DataAccess;

use App\Models\Donation;
use Illuminate\Pagination\LengthAwarePaginator;

class AttemptQueries
{
    public function queue(int $bankId, string $queue, int $perPage): LengthAwarePaginator
    {
        $query = Donation::where('blood_bank_id', $bankId)->with(['donorProfile', 'assessment']);
        if ($queue === 'collection') {
            $query->where('status', 'Eligible');
        } elseif ($queue === 'processing') {
            $query->whereHas('bloodUnit', fn ($unit) => $unit->where('collection_status', 'Successful')->whereNull('separation_outcome'));
        } elseif ($queue === 'laboratory') {
            $query->where(function ($laboratory) {
                $laboratory->where(function ($new) {
                    $new->whereHas('bloodUnit', fn ($unit) => $unit->where('collection_status', 'Successful'))
                        ->whereDoesntHave('laboratoryResult');
                })->orWhere(function ($pending) {
                    $pending->whereHas('bloodUnit', fn ($unit) => $unit->where('collection_status', 'Successful'))
                        ->whereHas('laboratoryResult', fn ($lab) => $lab->where('status', 'Pending'));
                });
            });
        } else {
            $query->where('status', 'Pending');
        }

        return $query->orderBy('registered_at')->orderBy('id')->paginate($perPage);
    }

    public function byReference(int $bankId, string $reference): Donation
    {
        return Donation::where('blood_bank_id', $bankId)->where('donation_reference', $reference)->firstOrFail();
    }

    public function find(int $bankId, int $id, bool $lock): Donation
    {
        $query = Donation::where('blood_bank_id', $bankId)->whereKey($id);
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }
}
