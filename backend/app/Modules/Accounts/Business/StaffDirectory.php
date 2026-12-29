<?php

namespace App\Modules\Accounts\Business;

use App\Models\BloodBank;
use App\Models\Hospital;
use App\Models\Role;
use App\Models\StaffAccount;
use App\Models\StaffAssignment;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class StaffDirectory
{
    public function __construct(private AccessPolicy $policy, private SessionAccess $access) {}

    public function serialize(StaffAccount $staff, StaffAssignment $actor): array
    {
        $query = $staff->assignments()->with(['role', 'bloodBank', 'hospital'])->orderBy('id');
        if (! $this->policy->network($actor)) {
            $query->where('blood_bank_id', $actor->blood_bank_id);
        }

        return $staff->only(['id', 'name', 'email', 'active', 'created_at']) + [
            'assignments' => $query->get()->map(fn ($assignment) => $this->access->assignment($assignment))->all(),
        ];
    }

    public function assignmentData(Request $request, StaffAssignment $actor): array
    {
        $data = $request->validate([
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'blood_bank_id' => ['nullable', 'integer', 'exists:blood_banks,id'],
            'hospital_id' => ['nullable', 'integer', 'exists:hospitals,id'],
        ]);
        $role = Role::findOrFail($data['role_id']);
        if (! $this->policy->roles($actor)->contains('id', $role->id)) {
            throw new AuthorizationException;
        }
        $bank = $data['blood_bank_id'] ?? null;
        $hospital = $data['hospital_id'] ?? null;
        if (! $this->policy->network($actor)) {
            if (($bank !== null && (int) $bank !== (int) $actor->blood_bank_id) || $hospital !== null) {
                throw new AuthorizationException;
            }
            $bank = $actor->blood_bank_id;
        }
        $valid = match ($role->scope) {
            'system' => $bank === null && $hospital === null,
            'bank' => $bank !== null && $hospital === null && BloodBank::whereKey($bank)->where('active', true)->exists(),
            'hospital' => $hospital !== null && $bank === null && Hospital::whereKey($hospital)->where('active', true)->exists(),
            default => false,
        };
        if (! $valid) {
            throw ValidationException::withMessages(['role_id' => ['The role must match an active organization of its scope.']]);
        }

        return ['role_id' => $role->id, 'scope' => $role->scope, 'blood_bank_id' => $bank, 'hospital_id' => $hospital];
    }

    public function create(Request $request): StaffAccount
    {
        $actor = $this->policy->context($request, 'staff.create');
        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'max:255'],
        ]);
        if (LocalAccounts::actorForEmail($input['email']) !== null) {
            throw ValidationException::withMessages(['email' => ['This email is reserved for a local demo account.']]);
        }
        $assignment = $this->assignmentData($request, $actor);

        return DB::transaction(function () use ($request, $actor, $input, $assignment) {
            $this->lockBanks([$assignment['blood_bank_id']]);
            $this->lockActor($request, $actor, 'staff.create');
            $this->assertEmailAvailable($input['email']);
            $staff = StaffAccount::create([
                'name' => $input['name'], 'email' => $input['email'], 'password_hash' => Hash::make($input['password']),
                'active' => true, 'created_at' => now(),
            ]);
            $staff->assignments()->create($assignment + ['assigned_by_staff_id' => $actor->staff_account_id, 'assigned_at' => now()]);

            return $staff;
        });
    }

    public function update(Request $request, StaffAccount $staff): StaffAccount
    {
        $actor = $this->policy->context($request, 'staff.update');
        $input = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'], 'email' => ['sometimes', 'required', 'email', 'max:255'],
            'active' => ['sometimes', 'boolean'], 'assignment_id' => ['sometimes', 'integer'],
        ]);
        $replacement = $request->has('role_id') ? $this->assignmentData($request, $actor) : null;
        if (! $replacement && ($request->has('blood_bank_id') || $request->has('hospital_id') || $request->has('assignment_id'))) {
            throw ValidationException::withMessages(['role_id' => ['Select the role when changing an assignment.']]);
        }

        return DB::transaction(function () use ($request, $staff, $actor, $input, $replacement) {
            $bankIds = $staff->assignments()->whereNull('removed_at')->pluck('blood_bank_id')->all();
            $bankIds[] = $replacement['blood_bank_id'] ?? null;
            $this->lockBanks($bankIds);
            $this->lockActor($request, $actor, 'staff.update');
            $staff = StaffAccount::whereKey($staff->id)->lockForUpdate()->firstOrFail();
            if (isset($input['email']) && $input['email'] !== $staff->email) {
                if (LocalAccounts::actorForEmail($staff->email) !== null || LocalAccounts::actorForEmail($input['email']) !== null) {
                    throw ValidationException::withMessages(['email' => ['Local demo account emails are reserved and cannot be changed.']]);
                }
                $this->assertEmailAvailable($input['email'], $staff->id);
            }
            if (array_key_exists('active', $input) && ! $input['active'] && $staff->active) {
                foreach ($staff->assignments()->whereNull('removed_at')->with('role')->lockForUpdate()->get() as $assignment) {
                    $this->canRetire($assignment, $actor, true);
                }
            }
            if ($replacement) {
                $query = $staff->assignments()->whereNull('removed_at')->with('role');
                if (isset($input['assignment_id'])) {
                    $query->whereKey($input['assignment_id']);
                } elseif ($query->count() !== 1) {
                    throw ValidationException::withMessages(['assignment_id' => ['Select the current assignment to replace.']]);
                }
                $old = $query->lockForUpdate()->first();
                if (! $old) {
                    throw ValidationException::withMessages(['assignment_id' => ['The selected current assignment does not belong to this account.']]);
                }
                $same = (int) $old->role_id === (int) $replacement['role_id']
                    && $old->blood_bank_id == $replacement['blood_bank_id'] && $old->hospital_id == $replacement['hospital_id'];
                if (! $same) {
                    $this->canRetire($old, $actor);
                    $this->retire($old, $actor);
                    $staff->assignments()->create($replacement + ['assigned_by_staff_id' => $actor->staff_account_id, 'assigned_at' => now()]);
                }
            }
            $staff->fill(array_intersect_key($input, array_flip(['name', 'email', 'active'])))->save();

            return $staff;
        });
    }

    public function remove(Request $request, int $id): StaffAssignment
    {
        $actor = $this->policy->context($request, 'staff.remove');
        $target = StaffAssignment::with('role')->findOrFail($id);
        $this->assertRemovalScope($target, $actor);

        return DB::transaction(function () use ($request, $actor, $target) {
            $this->lockBanks([$target->blood_bank_id]);
            $this->lockActor($request, $actor, 'staff.remove');
            $target = StaffAssignment::with('role')->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $this->assertRemovalScope($target, $actor);
            if ($target->removed_at !== null) {
                throw new ConflictHttpException('This assignment is already removed.');
            }
            $this->canRetire($target, $actor);
            $this->retire($target, $actor);

            return $target;
        });
    }

    private function assertRemovalScope(StaffAssignment $target, StaffAssignment $actor): void
    {
        if (! $this->policy->network($actor) && ($target->scope !== 'bank'
            || (int) $target->blood_bank_id !== (int) $actor->blood_bank_id
            || in_array($target->role->code, ['bank_hrm', 'bank_administrator'], true))) {
            throw new AuthorizationException;
        }
    }

    private function canRetire(StaffAssignment $assignment, StaffAssignment $actor, bool $deactivatingAccount = false): void
    {
        if ((int) $assignment->staff_account_id === (int) $actor->staff_account_id) {
            throw new ConflictHttpException('You cannot remove your own access.');
        }
        if ($assignment->role->code === 'bank_administrator') {
            // Every retirement/deactivation/replacement locks this bank first.
            // Locking reads see the latest committed state after waiting for the
            // bank lock, rather than a pre-wait REPEATABLE READ snapshot.
            $others = DB::table('staff_assignments as a')->join('roles as r', 'r.id', '=', 'a.role_id')
                ->join('staff_accounts as s', 's.id', '=', 'a.staff_account_id')
                ->where('a.blood_bank_id', $assignment->blood_bank_id)->whereNull('a.removed_at')
                ->where('a.id', '<>', $assignment->id)->where('r.code', 'bank_administrator')->where('s.active', true)
                ->when($deactivatingAccount, fn ($q) => $q->where('a.staff_account_id', '<>', $assignment->staff_account_id))
                ->select('a.id')->lockForUpdate()->get()->count();
            if ($others === 0) {
                throw new ConflictHttpException('The bank must retain an active administrator.');
            }
        }
    }

    private function retire(StaffAssignment $assignment, StaffAssignment $actor): void
    {
        $assignment->update(['removed_at' => now(), 'removed_by_staff_id' => $actor->staff_account_id]);
    }

    private function lockBanks(array $ids): void
    {
        BloodBank::whereIn('id', array_values(array_unique(array_filter($ids))))->orderBy('id')->lockForUpdate()->get();
    }

    private function lockActor(Request $request, StaffAssignment $actor, string $permission): void
    {
        StaffAccount::whereKey($actor->staff_account_id)->lockForUpdate()->firstOrFail();
        StaffAssignment::whereKey($actor->id)->lockForUpdate()->firstOrFail();
        $fresh = $this->policy->context($request, $permission);
        if ($fresh->id !== $actor->id) {
            throw new AuthorizationException;
        }
    }

    private function assertEmailAvailable(string $email, ?int $except = null): void
    {
        if (StaffAccount::where('email', $email)->when($except, fn ($q) => $q->where('id', '<>', $except))->exists()) {
            throw new ConflictHttpException('This sign-in email is already registered.');
        }
    }
}
