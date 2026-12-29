<?php

namespace App\Modules\Analytics\Business;

use App\Models\BloodBank;
use App\Models\ForecastRun;
use App\Models\StaffAssignment;
use App\Modules\Analytics\DataAccess\ForecastDemandHistory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QueueForecast
{
    public function create(StaffAssignment $actor, array $series, int $days, ForecastDemandHistory $demand): ForecastRun
    {
        $start = CarbonImmutable::now('Asia/Damascus')->startOfDay();
        $from = $start->subDays($days);
        $through = $start->subDay()->toDateString();
        $demo = ForecastCoverage::isDemo($actor->bloodBank);
        $dataset = $demo ? ForecastCoverage::DEMO : ForecastCoverage::ATTESTED;

        return DB::transaction(function () use ($actor, $series, $days, $demand, $from, $start, $through, $demo, $dataset) {
            $bank = BloodBank::whereKey($actor->blood_bank_id)->lockForUpdate()->firstOrFail();
            if (! $demo && ! ForecastCoverage::attested($bank, $from->toDateString(), $through)) {
                throw ValidationException::withMessages([
                    'history' => "This bank needs verified complete request history from {$from->toDateString()} through {$through}.",
                ]);
            }
            $history = $demo ? $demand->readDemo($bank->id, $series, $from, $start)
                : $demand->read($bank->id, $series, $from, $start);
            if ($history === null) {
                throw ValidationException::withMessages([
                    'history' => 'Sample demand history is incomplete. Run php backend/artisan demo:seed-data and try again.',
                ]);
            }
            $input = [
                'prediction_date' => $start->toDateString(),
                'blood_type' => $series['abo_group'].$series['rh_factor'],
                'horizon_days' => $days,
                'history' => $history,
            ];
            $snapshot = hash('sha256', json_encode($input, JSON_THROW_ON_ERROR));
            $key = hash('sha256', json_encode([$actor->id, $series, $snapshot, PrototypeForecast::CHECKSUM, ...($demo ? [$dataset] : [])], JSON_THROW_ON_ERROR));
            $run = ForecastRun::where('blood_bank_id', $actor->blood_bank_id)
                ->where('requested_by_staff_id', $actor->staff_account_id)
                ->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($run && $run->status !== 'failed') {
                return $run;
            }

            $now = CarbonImmutable::now('UTC');
            $run ??= new ForecastRun([
                'blood_bank_id' => $actor->blood_bank_id, 'requested_by_staff_id' => $actor->staff_account_id,
                'idempotency_key' => $key, 'input_fingerprint' => $snapshot,
                'as_of' => $now, 'timezone' => $start->timezoneName,
                'history_start' => $from->toDateString(), 'history_end' => $through, 'data_complete_through' => $through,
                'forecast_start' => $start->toDateString(), 'horizon_days' => $days,
                'target_definition_version' => 'addressed-request-units-v1', 'dataset_version' => $dataset,
                'feature_version' => 'lag-1-7-recursive-v1', 'attribution_version' => 'original-addressed-bank-v1',
                'model_version' => PrototypeForecast::MODEL, 'model_checksum' => PrototypeForecast::CHECKSUM,
                'model_artifact_reference' => 'ai/model/blood_demand_model.joblib',
                'snapshot_reference' => 'forecast_runs.parameters.input', 'snapshot_checksum' => $snapshot,
                'parameters' => ['input' => $input, 'series' => $series, 'assignment_id' => $actor->id],
                'result_manifest' => [], 'coverage' => ['complete_days' => $days],
                'quality_flags' => $demo
                    ? ['Synthetic demo request history', 'Experimental recursive model trained on pooled demand']
                    : ['Experimental recursive model trained on pooled demand'],
            ]);
            $run->fill([
                'status' => 'queued', 'requested_at' => $now, 'started_at' => null, 'completed_at' => null,
                'error_code' => null, 'error_message' => null,
            ])->save();

            // The queue and run share the MySQL transaction.
            Bus::dispatch((new RunForecast($run->id))->onConnection('database')->onQueue('forecasts')->beforeCommit());

            return $run;
        }, 3);
    }
}
