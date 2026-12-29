<?php

namespace App\Modules\Donors\Presentation;

use App\Modules\Donations\Business\IntakeAccess;
use App\Modules\Donors\Business\DonorRegistry;
use App\Modules\Donors\DataAccess\DonorQueries;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class DonorController
{
    private function fields(Request $request, bool $registering = false): array
    {
        $registrationField = $registering ? 'required' : 'nullable';

        return $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'national_id' => [$registrationField, 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:255', 'regex:/^[+()0-9 .\-]+$/', 'regex:/(?:\D*\d){3}/'],
            'address' => [$registrationField, 'string', 'max:255'],
        ]);
    }

    public function index(Request $request, DonorQueries $donors)
    {
        app(IntakeAccess::class)->actor($request, 'donors.manage');
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:255'],
            'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100']]);

        return ApiResponse::page($donors->search($data['q'], $data['per_page'] ?? 25));
    }

    public function store(Request $request)
    {
        app(IntakeAccess::class)->actor($request, 'donors.manage');
        $data = $this->fields($request, registering: true);
        [$donor, $existing] = app(DonorRegistry::class)->register($request, $data);

        return response()->json(['data' => ['donor' => $donor, 'existing' => $existing]], $existing ? 200 : 201);
    }

    public function show(Request $request, int $id, DonorQueries $donors)
    {
        $access = app(IntakeAccess::class);
        $actor = $access->actor($request, 'donors.manage');
        $donor = $donors->find($id);
        $attempts = $donors->attempts($donor, $actor->blood_bank_id);

        return response()->json(['data' => ['donor' => $donor, 'attempts' => $attempts->map(fn ($attempt) => $access->detail($attempt))]]);
    }

    public function update(Request $request, int $id)
    {
        app(IntakeAccess::class)->actor($request, 'donors.manage');
        $data = $this->fields($request);
        $donor = app(DonorRegistry::class)->update($request, $id, $data);

        return response()->json(['data' => ['donor' => $donor]]);
    }
}
