<?php

namespace App\Modules\Analytics\Business;

use App\Models\ForecastRun;
use App\Models\StaffAssignment;
use App\Modules\Accounts\Business\AccessPolicy;
use App\Modules\Accounts\Business\SessionAccess;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class RunForecast implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 25;

    public function __construct(public readonly int $runId) {}

    public function handle(PrototypeForecast $provider): void
    {
        if (! ForecastRun::whereKey($this->runId)->where('status', 'queued')
            ->update(['status' => 'running', 'started_at' => now()])) {
            return;
        }

        $run = ForecastRun::findOrFail($this->runId);
        if (! $this->canRun($run)) {
            $this->recordFailure('FORECAST_ACCESS_CHANGED');

            return;
        }

        try {
            $points = $provider->predict($run->parameters['input']);
        } catch (Throwable) {
            $this->recordFailure('FORECAST_MODEL_UNAVAILABLE');

            return;
        }

        DB::transaction(function () use ($points) {
            $run = ForecastRun::lockForUpdate()->findOrFail($this->runId);
            if ($run->status !== 'running') {
                return;
            }
            if (! $this->canRun($run, lock: true)) {
                $this->recordFailure('FORECAST_ACCESS_CHANGED');

                return;
            }

            $now = now();
            $run->points()->createMany(array_map(fn ($point) => [
                ...$run->parameters['series'],
                'forecast_date' => $point['date'], 'predicted_units' => $point['predicted_units'],
                'method' => 'xgboost-recursive', 'result_status' => 'ok', 'quality_flags' => [],
                'generated_at' => $now,
            ], $points));
            $run->update([
                'status' => 'succeeded', 'completed_at' => $now,
                'result_manifest' => ['point_count' => count($points)],
            ]);
        }, 3);
    }

    public function failed(?Throwable $error): void
    {
        $this->recordFailure('FORECAST_EXECUTION_FAILED');
    }

    private function recordFailure(string $code): void
    {
        ForecastRun::whereKey($this->runId)->whereIn('status', ['queued', 'running'])
            ->update(['status' => 'failed', 'completed_at' => now(), 'error_code' => $code]);
    }

    private function canRun(ForecastRun $run, bool $lock = false): bool
    {
        if (! app()->environment(['local', 'testing'])) {
            return false;
        }

        $query = StaffAssignment::where('staff_account_id', $run->requested_by_staff_id)
            ->where('blood_bank_id', $run->blood_bank_id)->whereNull('removed_at');
        $actor = ($lock ? $query->lockForUpdate() : $query)->find($run->parameters['assignment_id']);
        if (! $actor) {
            return false;
        }
        $staffQuery = $actor->staffAccount();
        $bankQuery = $actor->bloodBank();
        $actor->setRelation('bloodBank', ($lock ? $bankQuery->lockForUpdate() : $bankQuery)->first());
        $staff = ($lock ? $staffQuery->lockForUpdate() : $staffQuery)->first();

        return $staff?->active === true && app(SessionAccess::class)->valid($actor)
            && in_array('forecasts.generate', AccessPolicy::permissions($actor), true)
            && ($run->dataset_version === ForecastCoverage::DEMO
                ? ForecastCoverage::isDemo($actor->bloodBank)
                : config('services.forecast.prototype_enabled') && ForecastCoverage::attested(
                    $actor->bloodBank, $run->history_start->toDateString(), $run->history_end->toDateString()));
    }
}
