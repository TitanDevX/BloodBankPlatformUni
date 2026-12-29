<?php

namespace App\Modules\Donations\Presentation;

use App\Modules\Donations\Business\ComponentExpiry;
use App\Modules\Donations\Business\IntakeAccess;
use App\Modules\Donations\Business\ProcessingWorkflow;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProcessingController
{
    public function save(Request $request, int $id)
    {
        app(IntakeAccess::class)->actor($request, 'processing.manage');
        $successful = $request->input('outcome') === 'successful';
        $data = $request->validate([
            'bag_reference' => ['required', 'string', 'max:255'],
            'outcome' => ['required', Rule::in(['successful', 'unsuccessful'])],
            'failure_reason' => [Rule::requiredIf(! $successful), 'nullable', 'string', 'max:255'],
            'components' => [Rule::requiredIf($successful), 'array', 'min:1'],
            'components.*.component_reference' => ['required', 'string', 'max:255', 'distinct:strict'],
            'components.*.component_type' => [Rule::requiredIf($successful), Rule::in(['packed_red_cells', 'platelets', 'fresh_frozen_plasma'])],
            'components.*.volume_ml' => [Rule::requiredIf($successful), 'numeric', 'decimal:0,4', 'min:0.0001', 'max:99999999.9999'],
            'components.*.expiry_profile' => [Rule::requiredIf($successful), Rule::in(collect(app(ComponentExpiry::class)->profiles())->flatMap(fn (array $profiles) => array_keys($profiles))->all())],
            'components.*.processing_decision' => [Rule::requiredIf($successful), Rule::in(['accepted', 'rejected'])],
        ]);
        $attempt = app(ProcessingWorkflow::class)->save($request, $id, $data);

        return response()->json(['data' => ['attempt' => app(IntakeAccess::class)->detail($attempt, true)]]);
    }
}
