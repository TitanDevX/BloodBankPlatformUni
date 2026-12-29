<?php

namespace App\Modules\Requests\Presentation;

use App\Models\Request as BloodRequest;
use App\Modules\Accounts\Business\SessionAccess;
use App\Modules\Requests\Business\RequestWorkflow;
use App\Support\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class RequestController
{
    private const COMPONENT_TYPES = ['packed_red_cells', 'platelets', 'fresh_frozen_plasma'];

    public function match(Request $request)
    {
        $data = $request->validate($this->criteriaRules());

        return response()->json(['data' => app(RequestWorkflow::class)->match($request, $data)]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->criteriaRules() + [
            'patient_reference' => ['required', 'string', 'min:1', 'max:100'],
            'needed_by_at' => ['required', 'date'],
            'urgency' => ['required', 'string', 'min:1', 'max:100'],
            'delivery_location' => ['required', 'string', 'min:1', 'max:255'],
            'requester_contact' => ['required', 'string', 'min:1', 'max:255'],
            'addressed_bank_public_id' => ['required', 'string', 'max:255'],
        ]);
        $key = $request->header('Idempotency-Key');
        if ($key !== null && (! is_string($key) || strlen($key) > 128 || preg_match('/^[A-Za-z0-9._:-]+$/', $key) !== 1)) {
            throw new ConflictHttpException('The request retry key is invalid.');
        }
        $data['needed_by_at'] = CarbonImmutable::parse($data['needed_by_at'])->utc()->format('Y-m-d H:i:s.u');
        $result = app(RequestWorkflow::class)->submit($request, $data, $key);

        return response()->json(['data' => ['request' => $this->present($result['request']), 'replayed' => $result['replayed']]], $result['replayed'] ? 200 : 201);
    }

    public function index(Request $request)
    {
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100'], 'status' => ['sometimes', 'in:Pending,Rejected,Accepted']]);
        $bankView = in_array('requests.bank', app(SessionAccess::class)->session($request)['permissions'], true);
        $page = app(RequestWorkflow::class)->list($request, $data['page'] ?? 1, $data['per_page'] ?? 25, $data['status'] ?? null);
        if (! $bankView) {
            $page->getCollection()->where('status', 'Accepted')->load('allocations.bloodComponent');
        }
        $page->setCollection($page->getCollection()->map(fn (BloodRequest $item) => $this->present($item, $bankView)));

        return ApiResponse::page($page);
    }

    public function accept(Request $request, int $id)
    {
        $result = app(RequestWorkflow::class)->accept($request, $id);

        return response()->json(['data' => [
            'request' => $this->present($result['request'], true),
            'allocated_component_references' => $result['allocated'],
            'automatically_rejected_requests' => $result['automatic_rejections'],
            'delivery_status' => 'not_recorded',
        ]]);
    }

    public function reject(Request $request, int $id)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:1', 'max:255']]);
        $result = app(RequestWorkflow::class)->reject($request, $id, $data['reason']);

        return response()->json(['data' => ['request' => $this->present($result, true)]]);
    }

    private function criteriaRules(): array
    {
        return [
            'component_type' => ['required', Rule::in(self::COMPONENT_TYPES)],
            'abo_group' => ['required', Rule::in(['A', 'B', 'AB', 'O'])],
            'rh_factor' => ['required', Rule::in(['+', '-'])],
            'quantity_units' => ['required', 'integer', 'min:1', 'max:2147483647'],
        ];
    }

    private function present(BloodRequest $item, bool $bankView = false): array
    {
        $result = [
            'id' => $item->id,
            'request_reference' => $item->request_reference,
            'status' => $item->status,
            'patient_reference' => $item->patient_reference,
            'component_type' => $item->component_type,
            'abo_group' => $item->abo_group,
            'rh_factor' => $item->rh_factor,
            'quantity_units' => $item->quantity_units,
            'needed_by_at' => $item->needed_by_at?->toISOString(),
            'urgency' => $item->urgency,
            'delivery_location' => $item->delivery_location,
            'requester_contact' => $item->requester_contact,
            'submitted_at' => $item->submitted_at?->toISOString(),
            'rejection_reason' => $item->rejection_reason,
            'rejection_source' => $item->rejection_source,
            'decided_at' => $item->accepted_at?->toISOString() ?? $item->rejected_at?->toISOString(),
        ];
        if ($bankView) {
            $result['hospital_name'] = $item->hospital?->display_name;
        } elseif ($item->relationLoaded('allocations')) {
            $result['reserved_components'] = $item->allocations->map(fn ($allocation) => [
                'component_reference' => $allocation->bloodComponent->component_reference,
                'expires_at' => $allocation->bloodComponent->expires_at?->toISOString(),
            ])->values();
        }

        return $result;
    }
}
