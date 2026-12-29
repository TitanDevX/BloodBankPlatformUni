<?php

namespace App\Modules\Donations\Presentation;

use App\Modules\Donations\Business\CollectionLabels;
use App\Modules\Donations\Business\CollectionWorkflow;
use App\Modules\Donations\Business\IntakeAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CollectionController
{
    public function labels(Request $request, int $id, CollectionLabels $labels)
    {
        $access = app(IntakeAccess::class);
        $attempt = $access->attempt($access->actor($request, 'screening.manage'), $id);
        abort_unless($attempt->status === 'Eligible' && $attempt->assessment()->value('final_decision') === 'Eligible', 409, 'Labels are available for eligible donations before collection starts.');
        $data = $request->validate([
            'sample_count' => ['sometimes', 'required', 'integer', 'between:1,'.CollectionLabels::MAX_SAMPLE_COUNT],
        ]);

        return response()->json(['data' => $labels->prepare($attempt, $data['sample_count'] ?? CollectionLabels::DEFAULT_SAMPLE_COUNT)])
            ->header('Cache-Control', 'no-store');
    }

    public function start(Request $request, int $id)
    {
        app(IntakeAccess::class)->actor($request, 'collection.manage');
        $data = $request->validate([
            'donor_reference' => ['required', 'string', 'max:255'],
            'bag_reference' => ['required', 'string', 'max:255'],
            'samples' => ['required', 'array', 'min:1'],
            'samples.*' => ['required', 'string', 'min:1', 'max:255', 'distinct:strict'],
            'labels_confirmed' => ['required', 'accepted'],
        ]);
        $attempt = app(CollectionWorkflow::class)->start($request, $id, $data);

        return response()->json(['data' => ['attempt' => app(IntakeAccess::class)->detail($attempt, true)]]);
    }

    public function finish(Request $request, int $id)
    {
        app(IntakeAccess::class)->actor($request, 'collection.manage');
        $unsuccessful = $request->input('outcome') === 'unsuccessful';
        $data = $request->validate([
            'outcome' => ['required', Rule::in(['successful', 'unsuccessful'])],
            'volume_ml' => ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:99999999.9999'],
            'failure_reason' => [Rule::requiredIf($unsuccessful), Rule::prohibitedIf(! $unsuccessful), 'nullable', 'string', 'max:255'],
        ]);
        $attempt = app(CollectionWorkflow::class)->finish($request, $id, $data);

        return response()->json(['data' => ['attempt' => app(IntakeAccess::class)->detail($attempt, true)]]);
    }
}
