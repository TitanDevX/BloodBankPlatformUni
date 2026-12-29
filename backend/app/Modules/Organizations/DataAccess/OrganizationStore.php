<?php

namespace App\Modules\Organizations\DataAccess;

use App\Models\BloodBank;
use App\Models\Hospital;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

class OrganizationStore
{
    public function list(string $kind, int $perPage): LengthAwarePaginator
    {
        $model = $kind === 'blood-banks' ? BloodBank::class : Hospital::class;

        return $model::orderBy('display_name')->paginate($perPage);
    }

    public function create(string $kind, array $data): Model
    {
        $model = $kind === 'blood-banks' ? BloodBank::class : Hospital::class;

        return $model::create($data);
    }
}
