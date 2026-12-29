<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DemandForecast extends Model
{
    use HasFactory;

    protected $table = 'demand_forecasts';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'forecast_date' => 'immutable_date',
            'predicted_units' => 'decimal:4',
            'p10_units' => 'decimal:4',
            'p50_units' => 'decimal:4',
            'p90_units' => 'decimal:4',
            'quality_flags' => 'array',
            'generated_at' => 'immutable_datetime',
        ];
    }

    public function forecastRun(): BelongsTo
    {
        return $this->belongsTo(ForecastRun::class, 'forecast_run_id');
    }
}
