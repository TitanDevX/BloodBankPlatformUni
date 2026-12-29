<?php

namespace App\Modules\Donations\Presentation;

use App\Modules\Accounts\Business\AccessPolicy;
use App\Modules\Donations\Business\AttemptIntake;
use App\Modules\Donations\Business\IntakeAccess;
use App\Modules\Donations\DataAccess\AttemptQueries;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class AttemptController
{
    public function index(Request $request, AttemptQueries $attempts)
    {
        $access = app(IntakeAccess::class);
        $data = $request->validate(['queue' => ['sometimes', 'in:screening,collection,processing,laboratory'],
            'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100']]);
        $queue = $data['queue'] ?? 'screening';
        $permission = match ($queue) {
            'processing' => 'processing.manage',
            'laboratory' => 'laboratory.record',
            default => 'attempts.view',
        };
        $actor = $access->actor($request, $permission);
        $page = $attempts->queue($actor->blood_bank_id, $queue, $data['per_page'] ?? 25);
        $page->setCollection($page->getCollection()->map(fn ($attempt) => $access->detail($attempt)));

        return ApiResponse::page($page);
    }

    public function store(Request $request, int $id)
    {
        $access = app(IntakeAccess::class);
        $access->actor($request, 'attempts.register');
        [$attempt, $existing] = app(AttemptIntake::class)->register($request, $id);

        return response()->json(['data' => ['attempt' => $access->detail($attempt), 'existing' => $existing]], $existing ? 200 : 201);
    }

    public function show(Request $request, int $id)
    {
        $access = app(IntakeAccess::class);
        $actor = $access->actor($request, 'attempts.view');

        $permissions = AccessPolicy::permissions($actor);
        $includeLaboratoryDetails = count(array_intersect($permissions, ['laboratory.record', 'laboratory.finalize'])) > 0;
        $includeCollectionRecords = count(array_intersect($permissions, ['collection.manage', 'processing.manage', 'laboratory.record', 'laboratory.finalize'])) > 0;

        return response()->json(['data' => ['attempt' => $access->detail($access->attempt($actor, $id), $includeCollectionRecords, $includeLaboratoryDetails)]]);
    }

    public function reference(Request $request, string $reference, AttemptQueries $attempts)
    {
        $access = app(IntakeAccess::class);
        $actor = $access->actor($request, 'attempts.view');
        $attempt = $attempts->byReference($actor->blood_bank_id, $reference);

        $permissions = AccessPolicy::permissions($actor);
        $includeLaboratoryDetails = count(array_intersect($permissions, ['laboratory.record', 'laboratory.finalize'])) > 0;
        $includeCollectionRecords = count(array_intersect($permissions, ['collection.manage', 'processing.manage', 'laboratory.record', 'laboratory.finalize'])) > 0;

        return response()->json(['data' => ['attempt' => $access->detail($attempt, $includeCollectionRecords, $includeLaboratoryDetails)]]);
    }

    public function ticket(Request $request, int $id)
    {
        $access = app(IntakeAccess::class);
        $actor = $access->actor($request, 'tickets.view');
        $attempt = $access->attempt($actor, $id);

        return response()->json(['data' => ['attempt_id' => $attempt->id, 'donation_reference' => $attempt->donation_reference,
            'bank_name' => $actor->bloodBank->display_name, 'donor_name' => $attempt->donorProfile->full_name]]);
    }
}
