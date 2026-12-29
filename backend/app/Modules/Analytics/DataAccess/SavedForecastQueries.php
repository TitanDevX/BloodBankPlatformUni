<?php

namespace App\Modules\Analytics\DataAccess;

use App\Models\ForecastRun;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class SavedForecastQueries
{
    public function list(int $bankId, int $page): LengthAwarePaginator
    {
        return $this->savedRuns($bankId)->orderByDesc('completed_at')->orderByDesc('id')
            ->paginate(25, ['id', 'status', 'forecast_start', 'horizon_days', 'completed_at', 'model_version'], 'page', $page);
    }

    public function find(int $bankId, int $id): ForecastRun
    {
        return $this->savedRuns($bankId)->findOrFail($id);
    }

    public function points(ForecastRun $run): Collection
    {
        return $run->points()->orderBy('forecast_date')->orderBy('component_type')->orderBy('abo_group')->orderBy('rh_factor')
            ->get(['component_type', 'abo_group', 'rh_factor', 'forecast_date', 'predicted_units', 'p10_units', 'p50_units', 'p90_units', 'result_status', 'quality_flags']);
    }

    private function savedRuns(int $bankId): Builder
    {
        return ForecastRun::where('blood_bank_id', $bankId)->whereIn('status', ['succeeded', 'partial']);
    }
}
