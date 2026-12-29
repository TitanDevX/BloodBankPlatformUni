<?php

namespace App\Modules\Donations\Presentation;

use App\Modules\Donations\Business\IntakeAccess;
use App\Modules\Donations\Business\ScreeningDecision;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AssessmentController
{
    public function store(Request $request, int $id)
    {
        $access = app(IntakeAccess::class);
        $access->actor($request, 'screening.manage');
        $deferred = $request->input('final_decision') === 'Deferred';
        $temporary = $request->input('deferral_type') === 'temporary';
        $data = $request->validate([
            'answers' => ['required', 'array', function ($attribute, $value, $fail) {
                if (array_is_list($value)) {
                    $fail('Assessment answers must be a named JSON object.');
                }
            }],
            'answers.abo_group' => ['nullable', 'string', Rule::in(['A', 'B', 'AB', 'O'])],
            'answers.rh_factor' => ['nullable', 'string', Rule::in(['+', '-'])],
            'weight_kg' => ['required', 'numeric', 'decimal:0,4', 'min:0.0001', 'max:99999999.9999'],
            'hemoglobin_g_dl' => ['required', 'numeric', 'decimal:0,4', 'min:0.0001', 'max:99999999.9999'],
            'systolic_bp_mmhg' => ['required', 'integer', 'between:1,2147483647'],
            'diastolic_bp_mmhg' => ['required', 'integer', 'between:1,2147483647'],
            'pulse_bpm' => ['required', 'integer', 'between:1,2147483647'],
            'temperature_c' => ['required', 'numeric', 'decimal:0,4', 'min:0.0001', 'max:99999999.9999'],
            'final_decision' => ['required', Rule::in(['Eligible', 'Deferred'])],
            'deferral_type' => [Rule::requiredIf($deferred), Rule::prohibitedIf(! $deferred), 'nullable', Rule::in(['temporary', 'permanent'])],
            'deferral_reason' => [Rule::requiredIf($deferred), Rule::prohibitedIf(! $deferred), 'nullable', 'string', 'max:255'],
            'deferral_until' => [Rule::requiredIf($deferred && $temporary), Rule::prohibitedIf(! $deferred || ! $temporary), 'nullable', 'date_format:Y-m-d', 'after:today'],
        ], [], ['answers.abo_group' => 'ABO blood group', 'answers.rh_factor' => 'RhD']);
        // Preserve the open-ended answers object after validating its two typing fields.
        $data['answers'] = $request->input('answers');
        $attempt = app(ScreeningDecision::class)->record($request, $id, $data);

        return response()->json(['data' => ['attempt' => $access->detail($attempt)]]);
    }
}
