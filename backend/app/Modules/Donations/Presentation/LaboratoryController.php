<?php

namespace App\Modules\Donations\Presentation;

use App\Modules\Donations\Business\IntakeAccess;
use App\Modules\Donations\Business\LaboratoryWorkflow;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LaboratoryController
{
    public function record(Request $request, int $id)
    {
        app(IntakeAccess::class)->actor($request, 'laboratory.record');
        $data = $request->validate([
            'sample_references' => ['required', 'array', 'min:1'],
            'sample_references.*' => ['required', 'string', 'max:255', 'distinct:strict'],
            'results' => ['required', 'array'],
            'results.hiv' => ['required', Rule::in(['negative', 'reactive', 'inconclusive'])],
            'results.hbv' => ['required', Rule::in(['negative', 'reactive', 'inconclusive'])],
            'results.hcv' => ['required', Rule::in(['negative', 'reactive', 'inconclusive'])],
            'results.syphilis' => ['required', Rule::in(['negative', 'reactive', 'inconclusive'])],
            'abo_group' => ['required', Rule::in(['A', 'B', 'AB', 'O'])],
            'rh_factor' => ['required', Rule::in(['+', '-'])],
        ]);
        $attempt = app(LaboratoryWorkflow::class)->record($request, $id, $data);

        return response()->json(['data' => ['attempt' => app(IntakeAccess::class)->detail($attempt, true, includeLaboratoryDetails: true)]], 201);
    }

    public function finalize(Request $request, int $id)
    {
        app(IntakeAccess::class)->actor($request, 'laboratory.finalize');
        $data = $request->validate(['failure_reason' => ['sometimes', 'nullable', 'string', 'max:255']]);
        $attempt = app(LaboratoryWorkflow::class)->finalize($request, $id, $data);

        return response()->json(['data' => ['attempt' => app(IntakeAccess::class)->detail($attempt, true, includeLaboratoryDetails: true)]]);
    }
}
