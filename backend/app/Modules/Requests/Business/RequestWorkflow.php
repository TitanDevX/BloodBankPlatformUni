<?php

namespace App\Modules\Requests\Business;

use App\Models\BloodBank;
use App\Models\Hospital;
use App\Models\Request as BloodRequest;
use App\Models\StaffAssignment;
use App\Modules\Accounts\Business\LocalAccounts;
use App\Modules\Accounts\Business\SessionAccess;
use App\Modules\Inventory\Business\StockEligibility;
use App\Modules\Requests\DataAccess\RequestStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class RequestWorkflow
{
    private const POLICY_VERSION = 'p7-match-1';

    public function __construct(private readonly StockEligibility $stock, private readonly RequestStore $requests) {}

    public function match(HttpRequest $request, array $criteria): array
    {
        $actor = app(RequestAccess::class)->currentActor($request, 'requests.submit', 'hospital');

        return $this->matchForHospital($actor, $criteria);
    }

    public function submit(HttpRequest $request, array $data, ?string $idempotencyKey): array
    {
        return DB::transaction(function () use ($request, $data, $idempotencyKey) {
            $actor = app(RequestAccess::class)->currentActor($request, 'requests.submit', 'hospital');
            Hospital::whereKey($actor->hospital_id)->lockForUpdate()->firstOrFail();
            $payloadHash = hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            if ($idempotencyKey !== null) {
                $existing = $this->requests->findSubmission($actor->hospital_id, $actor->staff_account_id, $idempotencyKey);
                if ($existing) {
                    if (! hash_equals((string) $existing->submission_payload_hash, $payloadHash)) {
                        throw new ConflictHttpException('This retry key was already used for a different request.');
                    }

                    return ['request' => $existing, 'replayed' => true];
                }
            }

            $bank = BloodBank::where('public_id', $data['addressed_bank_public_id'])
                ->where('active', true)->lockForUpdate()->first();
            $match = $this->matchForHospital($actor, $data);
            if ($match['state'] !== 'matched' || $match['match']['blood_bank']['public_id'] !== $bank?->public_id) {
                throw new ConflictHttpException('The displayed match is no longer available. Search again before submitting.');
            }

            $now = $this->databaseNow();
            $created = $this->requests->create([
                'request_reference' => 'REQ-'.Str::upper((string) Str::ulid()),
                'hospital_id' => $actor->hospital_id,
                'patient_reference' => $data['patient_reference'],
                'submitted_by_staff_id' => $actor->staff_account_id,
                'component_type' => $data['component_type'],
                'abo_group' => $data['abo_group'],
                'rh_factor' => $data['rh_factor'],
                'quantity_units' => $data['quantity_units'],
                'needed_by_at' => $data['needed_by_at'],
                'urgency' => $data['urgency'],
                'delivery_location' => $data['delivery_location'],
                'requester_contact' => $data['requester_contact'],
                'status' => 'Pending', 'submitted_at' => $now,
                'addressed_bank_id' => $bank->id, 'matched_at' => $now,
                'matching_policy_version' => self::POLICY_VERSION,
                'submission_idempotency_key' => $idempotencyKey,
                'submission_payload_hash' => $idempotencyKey === null ? null : $payloadHash,
            ]);

            return ['request' => $created, 'replayed' => false];
        }, 3);
    }

    public function list(HttpRequest $request, int $page, int $perPage, ?string $status = null): LengthAwarePaginator
    {
        $access = app(RequestAccess::class);
        $session = app(SessionAccess::class)->session($request);
        if (in_array('requests.hospital', $session['permissions'], true)) {
            $actor = $access->actor($request, 'requests.hospital', 'hospital');

            return $this->requests->list('hospital_id', $actor->hospital_id, $page, $perPage, $status);
        }

        $actor = $access->actor($request, 'requests.bank', 'bank');

        return $this->requests->list('addressed_bank_id', $actor->blood_bank_id, $page, $perPage, $status);
    }

    public function accept(HttpRequest $request, int $id): array
    {
        return DB::transaction(function () use ($request, $id) {
            $actor = app(RequestAccess::class)->currentActor($request, 'requests.bank', 'bank');
            $bank = BloodBank::whereKey($actor->blood_bank_id)->lockForUpdate()->firstOrFail();
            $bloodRequest = $this->requests->lockAddressed($id, $bank->id);
            if ($bloodRequest->status !== 'Pending') {
                throw new ConflictHttpException('This request has already been decided.');
            }

            $decisionTime = $this->databaseNow();
            $components = $this->eligibleFor($bloodRequest, $bank->id, $decisionTime, true)->limit($bloodRequest->quantity_units)->get();
            if ($components->count() < $bloodRequest->quantity_units) {
                $this->rejectAutomatically($bloodRequest, $decisionTime, 'Insufficient eligible stock at acceptance.');

                return ['request' => $bloodRequest->fresh(), 'allocated' => [], 'automatic_rejections' => []];
            }

            foreach ($components as $component) {
                $this->requests->allocate([
                    'request_id' => $bloodRequest->id,
                    'blood_component_id' => $component->id,
                    'allocated_at' => $decisionTime,
                ]);
                $component->update(['status' => 'Allocated']);
            }
            $bloodRequest->update([
                'status' => 'Accepted', 'accepted_bank_id' => $bank->id,
                'accepted_by_staff_id' => $actor->staff_account_id, 'accepted_at' => $decisionTime,
            ]);

            $rejected = $this->reevaluateSimilar($bloodRequest, $bank->id, $decisionTime);

            return ['request' => $bloodRequest->fresh(), 'allocated' => $components->pluck('component_reference')->all(), 'automatic_rejections' => $rejected];
        }, 3);
    }

    public function reject(HttpRequest $request, int $id, string $reason): BloodRequest
    {
        return DB::transaction(function () use ($request, $id, $reason) {
            $actor = app(RequestAccess::class)->currentActor($request, 'requests.bank', 'bank');
            $bank = BloodBank::whereKey($actor->blood_bank_id)->lockForUpdate()->firstOrFail();
            $bloodRequest = $this->requests->lockAddressed($id, $bank->id);
            if ($bloodRequest->status !== 'Pending') {
                throw new ConflictHttpException('This request has already been decided.');
            }

            $bloodRequest->update([
                'status' => 'Rejected', 'rejected_by_staff_id' => $actor->staff_account_id,
                'rejected_at' => $this->databaseNow(), 'rejection_reason' => trim($reason), 'rejection_source' => 'manual',
            ]);

            return $bloodRequest->fresh();
        }, 3);
    }

    private function matchForHospital(StaffAssignment $actor, array $criteria): array
    {
        $hospital = Hospital::whereKey($actor->hospital_id)->where('active', true)->firstOrFail();
        if ($hospital->latitude === null || $hospital->longitude === null) {
            return ['state' => 'indeterminate', 'match' => null, 'warnings' => ['The hospital location is unavailable. Matching cannot be determined.']];
        }

        $counts = $this->stock->eligibleQuery($this->databaseNow())
            ->join('donations', 'donations.id', '=', 'blood_components.donation_id')
            ->where('blood_components.component_type', $criteria['component_type'])
            ->where('blood_components.abo_group', $criteria['abo_group'])
            ->where('blood_components.rh_factor', $criteria['rh_factor'])
            ->select('donations.blood_bank_id')
            ->selectRaw('COUNT(blood_components.id) AS eligible_units')
            ->groupBy('donations.blood_bank_id')->get()->keyBy('blood_bank_id');

        $demoHospital = $hospital->public_id === LocalAccounts::HOSPITAL;
        $banks = $demoHospital && ! LocalAccounts::enabled() ? collect()
            : BloodBank::whereIn('id', $counts->keys())->where('active', true)
                ->where('public_id', $demoHospital ? '=' : '!=', LocalAccounts::BANK)->get();
        $located = [];
        $unlocatedCount = 0;
        foreach ($banks as $bank) {
            $quantity = (int) $counts[$bank->id]->eligible_units;
            if ($quantity < (int) $criteria['quantity_units']) {
                continue;
            }
            if ($bank->latitude === null || $bank->longitude === null) {
                $unlocatedCount++;

                continue;
            }
            $located[] = ['bank' => $bank, 'distance' => $this->distanceKm(
                (float) $hospital->latitude, (float) $hospital->longitude,
                (float) $bank->latitude, (float) $bank->longitude,
            )];
        }
        usort($located, fn (array $a, array $b) => ($a['distance'] <=> $b['distance']) ?: strcmp($a['bank']->public_id, $b['bank']->public_id));
        $warnings = $unlocatedCount > 0 ? ['Some otherwise qualifying banks could not be ranked because their location is missing.'] : [];
        if ($located === []) {
            return ['state' => 'no_match', 'match' => null, 'warnings' => $warnings];
        }

        $choice = $located[0];

        return ['state' => 'matched', 'match' => [
            'blood_bank' => ['public_id' => $choice['bank']->public_id, 'display_name' => $choice['bank']->display_name],
            'distance_km' => round($choice['distance'], 2), 'quantity_units' => (int) $criteria['quantity_units'],
        ], 'warnings' => $warnings];
    }

    private function eligibleFor(BloodRequest $request, int $bankId, string $decisionTime, bool $lock): Builder
    {
        $query = $this->stock->eligibleQuery($decisionTime)
            ->where('component_type', $request->component_type)
            ->where('abo_group', $request->abo_group)
            ->where('rh_factor', $request->rh_factor)
            ->whereHas('donation', fn ($donations) => $donations->where('blood_bank_id', $bankId))
            ->orderBy('expires_at')->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query;
    }

    private function reevaluateSimilar(BloodRequest $accepted, int $bankId, string $decisionTime): array
    {
        $pending = $this->requests->lockSimilarPending($accepted, $bankId);
        $rejected = [];
        foreach ($pending as $candidate) {
            $available = $this->eligibleFor($candidate, $bankId, $decisionTime, true)->get()->count();
            if ($available < $candidate->quantity_units) {
                $this->rejectAutomatically($candidate, $decisionTime, 'Insufficient eligible stock after another similar request was accepted.');
                $rejected[] = $candidate->request_reference;
            }
        }

        return $rejected;
    }

    private function rejectAutomatically(BloodRequest $request, string $when, string $reason): void
    {
        $request->update(['status' => 'Rejected', 'rejected_by_staff_id' => null, 'rejected_at' => $when,
            'rejection_reason' => $reason, 'rejection_source' => 'automatic']);
    }

    private function databaseNow(): string
    {
        return (string) DB::scalar('SELECT UTC_TIMESTAMP(6)');
    }

    private function distanceKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $latDelta = deg2rad($lat2 - $lat1);
        $lonDelta = deg2rad($lon2 - $lon1);
        $a = sin($latDelta / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($lonDelta / 2) ** 2;

        return 6371.0088 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
