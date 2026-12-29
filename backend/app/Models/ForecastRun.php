<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ForecastRun extends Model
{
    use HasFactory;

    protected $table = 'forecast_runs';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'requested_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'as_of' => 'immutable_datetime',
            'history_start' => 'immutable_date',
            'history_end' => 'immutable_date',
            'data_complete_through' => 'immutable_date',
            'forecast_start' => 'immutable_date',
            'parameters' => 'array',
            'result_manifest' => 'array',
            'coverage' => 'array',
            'quality_flags' => 'array',
        ];
    }

    public function bloodBank(): BelongsTo
    {
        return $this->belongsTo(BloodBank::class, 'blood_bank_id');
    }

    public function requestedByStaff(): BelongsTo
    {
        return $this->belongsTo(StaffAccount::class, 'requested_by_staff_id');
    }

    public function points(): HasMany
    {
        return $this->hasMany(DemandForecast::class, 'forecast_run_id');
    }
}
