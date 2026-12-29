<?php

namespace App\Modules\Requests\Business;

use App\Models\StaffAssignment;
use App\Modules\Accounts\Business\AccessPolicy;
use App\Modules\Accounts\Business\SessionAccess;
use App\Modules\Accounts\DataAccess\StaffQueries;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RequestAccess
{
    public function __construct(private readonly StaffQueries $staff) {}

    public function actor(Request $request, string $permission, string $scope): StaffAssignment
    {
        $actor = app(AccessPolicy::class)->context($request, $permission);
        if ($actor->scope !== $scope) {
            throw new AuthorizationException;
        }

        if (DB::transactionLevel() > 0) {
            $user = $this->staff->lockAccount($actor->staff_account_id);
            $current = $this->staff->lockAssignment($actor->id);
            if (! $user?->active || ! $current || $current->removed_at !== null) {
                throw new AuthorizationException;
            }
            $actor = app(AccessPolicy::class)->context($request, $permission);
            if ($actor->scope !== $scope) {
                throw new AuthorizationException;
            }
        }

        return $actor;
    }

    public function currentActor(Request $request, string $permission, string $scope): StaffAssignment
    {
        $actor = $this->actor($request, $permission, $scope);
        if (! app(SessionAccess::class)->valid($actor)) {
            throw new AuthorizationException;
        }

        return $actor;
    }
}
