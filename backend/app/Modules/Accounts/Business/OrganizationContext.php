<?php

namespace App\Modules\Accounts\Business;

use App\Models\StaffAssignment;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;

class OrganizationContext
{
    public function requireActiveAssignment(): StaffAssignment
    {
        $request = request();
        $access = app(SessionAccess::class);
        try {
            $session = $access->session($request);
            $assignment = $access->assignments($access->user($request))->firstWhere('id', $session['active_assignment_id']);
        } catch (AuthenticationException) {
            throw new AuthorizationException('Organization authority is not established.');
        }
        if (! $assignment) {
            throw new AuthorizationException('Organization authority is not established.');
        }

        return $assignment;
    }
}
