<?php

namespace App\Modules\Accounts\Presentation;

use App\Models\StaffAccount;
use App\Modules\Accounts\Business\AccessPolicy;
use App\Modules\Accounts\Business\SessionAccess;
use App\Modules\Accounts\Business\StaffDirectory;
use App\Modules\Accounts\DataAccess\StaffQueries;
use App\Support\ApiResponse;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class StaffController
{
    public function __construct(private AccessPolicy $policy, private StaffDirectory $directory) {}

    public function index(Request $request, StaffQueries $staff)
    {
        $actor = $this->policy->context($request, 'staff.view');
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100']]);
        $page = $staff->list($this->policy->network($actor), $actor->blood_bank_id, $data['per_page'] ?? 25);
        $page->setCollection($page->getCollection()->map(fn ($staff) => $this->directory->serialize($staff, $actor)));

        return ApiResponse::page($page);
    }

    public function roles(Request $request)
    {
        $actor = $this->policy->context($request, 'staff.view');

        return response()->json(['data' => $this->policy->roles($actor)]);
    }

    public function store(Request $request)
    {
        try {
            $staff = $this->directory->create($request);
        } catch (QueryException $error) {
            return $this->uniqueError($error);
        }
        $actor = $this->policy->context($request, 'staff.create');

        return response()->json(['data' => $this->directory->serialize($staff, $actor)], 201);
    }

    public function update(Request $request, int $id)
    {
        $actor = $this->policy->context($request, 'staff.update');
        $staff = StaffAccount::findOrFail($id);
        try {
            $staff = $this->directory->update($request, $staff);
        } catch (QueryException $error) {
            return $this->uniqueError($error);
        }

        return response()->json(['data' => $this->directory->serialize($staff, $actor)]);
    }

    public function remove(Request $request, int $id)
    {
        $assignment = $this->directory->remove($request, $id)->load(['role', 'bloodBank', 'hospital']);

        return response()->json(['data' => app(SessionAccess::class)->assignment($assignment)]);
    }

    private function uniqueError(QueryException $error)
    {
        if (($error->errorInfo[1] ?? null) === 1062) {
            return ApiResponse::error('CONFLICT', 'This sign-in email is already registered.', 409);
        }
        throw $error;
    }
}
