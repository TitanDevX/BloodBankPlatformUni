<?php

namespace App\Modules\Accounts\Business;

use App\Models\StaffAccount;
use App\Models\StaffAssignment;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SessionAccess
{
    public function user(Request $request): StaffAccount
    {
        // Reload account state even if a guard was resolved earlier in the request.
        $user = Auth::id() ? StaffAccount::find(Auth::id()) : null;
        if (! $user || ! $user->active
            || (LocalAccounts::actorForEmail($user->email) !== null && ! LocalAccounts::available($request))) {
            if ($user) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
            throw new AuthenticationException;
        }

        return $user;
    }

    public function assignments(StaffAccount $user)
    {
        $actor = LocalAccounts::actorForEmail($user->email);

        return $user->assignments()->whereNull('removed_at')->with(['role', 'bloodBank', 'hospital'])
            ->get()->filter(fn ($assignment) => $this->valid($assignment)
                && ($actor === null || LocalAccounts::matches($actor, $assignment)))->values();
    }

    public function valid(StaffAssignment $assignment): bool
    {
        $scope = $assignment->role?->scope;

        return $scope === $assignment->scope && match ($scope) {
            'system' => $assignment->blood_bank_id === null && $assignment->hospital_id === null,
            'bank' => $assignment->bloodBank?->active === true && $assignment->hospital_id === null,
            'hospital' => $assignment->hospital?->active === true && $assignment->blood_bank_id === null,
            default => false,
        };
    }

    public function session(Request $request): array
    {
        $user = $this->user($request);
        $assignments = $this->assignments($user);
        $active = $assignments->firstWhere('id', $request->session()->get('active_assignment_id'));
        if (! $active && $assignments->count() === 1) {
            $active = $assignments->first();
        }
        $request->session()->put('active_assignment_id', $active?->id);

        return [
            'user' => $user->only(['id', 'name', 'email']),
            'assignments' => $assignments->map(fn ($assignment) => $this->assignment($assignment))->all(),
            'active_assignment_id' => $active?->id,
            'permissions' => AccessPolicy::permissions($active),
        ];
    }

    public function assignment(StaffAssignment $assignment): array
    {
        return [
            'id' => $assignment->id,
            'role' => $assignment->role->only(['id', 'code', 'display_name', 'scope']),
            'blood_bank' => $assignment->bloodBank?->only(['id', 'display_name']),
            'hospital' => $assignment->hospital?->only(['id', 'display_name']),
            'removed_at' => $assignment->removed_at?->toISOString(),
        ];
    }
}
