<?php

namespace App\Modules\Accounts\Business;

use App\Models\Role;
use App\Models\StaffAssignment;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

class AccessPolicy
{
    public static function permissions(?StaffAssignment $assignment): array
    {
        return match ($assignment?->role?->code) {
            'network_administrator' => ['organizations.manage', 'staff.view', 'staff.create', 'staff.update', 'staff.remove'],
            'bank_hrm' => ['staff.view', 'staff.create', 'staff.remove'],
            // Inherit implemented bank-role workflows in the current bank only.
            // Network/hospital powers and global staff editing are not bank roles.
            'bank_administrator' => ['staff.view', 'staff.create', 'staff.remove',
                'donors.manage', 'attempts.register', 'attempts.view', 'tickets.view', 'screening.manage', 'collection.manage',
                'processing.manage', 'laboratory.record', 'laboratory.finalize', 'requests.bank', 'inventory.view', 'inventory.expiry.view', 'inventory.disposal.record', 'forecasts.view', 'forecasts.generate'],
            'receptionist' => ['donors.manage', 'attempts.register', 'attempts.view', 'tickets.view'],
            'donor_screener' => ['screening.manage', 'attempts.view', 'tickets.view'],
            'collection_staff' => ['collection.manage', 'attempts.view', 'tickets.view'],
            'processing_technician' => ['processing.manage', 'attempts.view'],
            'laboratory_technician' => ['laboratory.record', 'laboratory.finalize', 'attempts.view'],
            'inventory_staff' => ['requests.bank', 'inventory.view', 'inventory.expiry.view', 'inventory.disposal.record'],
            'hospital_staff' => ['requests.hospital', 'requests.submit'],
            default => [],
        };
    }

    public function context(Request $request, string $permission): StaffAssignment
    {
        $access = app(SessionAccess::class);
        $data = $access->session($request);
        $user = $access->user($request);
        $assignment = $access->assignments($user)->firstWhere('id', $data['active_assignment_id']);
        if (! $assignment || ! in_array($permission, self::permissions($assignment), true)) {
            throw new AuthorizationException;
        }

        return $assignment;
    }

    public function network(StaffAssignment $actor): bool
    {
        return $actor->scope === 'system' && $actor->role->code === 'network_administrator';
    }

    public function roles(StaffAssignment $actor)
    {
        $query = Role::query();
        if (! $this->network($actor)) {
            $query->where('scope', 'bank')->whereNotIn('code', ['bank_hrm', 'bank_administrator']);
        }

        return $query->orderBy('display_name')->get();
    }
}
