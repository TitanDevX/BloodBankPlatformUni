<?php

namespace App\Modules\Inventory\Presentation;

use App\Modules\Accounts\Business\AccessPolicy;
use App\Modules\Inventory\DataAccess\DisposalStore;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class DisposalController
{
    public function store(Request $request, int $id, DisposalStore $disposals)
    {
        $policy = app(AccessPolicy::class);
        $policy->context($request, 'inventory.disposal.record');
        $data = $request->validate([
            'physical_disposal_confirmed' => ['required', 'accepted'],
            'disposed_at' => ['required', 'date'],
        ]);
        $disposedAt = CarbonImmutable::parse($data['disposed_at'])->utc();

        $record = DB::transaction(function () use ($policy, $request, $id, $disposedAt, $disposals) {
            $actor = $policy->context($request, 'inventory.disposal.record');
            $component = $disposals->lockComponent($id, $actor->blood_bank_id);
            if ($component->disposal()->exists()) {
                throw new ConflictHttpException('Physical disposal has already been recorded for this component.');
            }
            if ($component->status === 'Allocated' || $component->allocation()->exists()) {
                throw new ConflictHttpException('This component is reserved for a request.');
            }

            $now = CarbonImmutable::parse(DB::scalar('SELECT UTC_TIMESTAMP(6)'), 'UTC');
            $rejected = $component->status === 'Rejected' || $component->processing_decision === 'rejected';
            $expiry = $component->expires_at;
            if (! $rejected && (! $expiry || $expiry->year < 1000 || $expiry->greaterThan($now))) {
                throw new ConflictHttpException('Only expired or rejected components can be disposed of.');
            }

            $earliest = $rejected ? $component->created_at : $expiry->max($component->created_at);
            if ($disposedAt->lessThan($earliest) || $disposedAt->greaterThan($now)) {
                throw ValidationException::withMessages(['disposed_at' => 'Enter the actual disposal time after the component became eligible for disposal and no later than now.']);
            }

            return $disposals->record($component, $actor->staff_account_id, $disposedAt, $rejected ? 'Rejected component' : 'Expired component');
        }, 3);

        return response()->json(['data' => $record->only(['id', 'blood_component_id', 'disposed_by_staff_id', 'disposed_at'])], 201);
    }
}
