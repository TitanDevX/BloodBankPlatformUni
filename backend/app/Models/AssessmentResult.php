<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentResult extends Model
{
    use HasFactory;

    protected $table = 'assessment_results';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'weight_kg' => 'decimal:4',
            'hemoglobin_g_dl' => 'decimal:4',
            'temperature_c' => 'decimal:4',
            'deferral_until' => 'immutable_date',
            'assessed_at' => 'immutable_datetime',
        ];
    }

    public function donation(): BelongsTo
    {
        return $this->belongsTo(Donation::class, 'donation_id');
    }

    public function assessedByStaff(): BelongsTo
    {
        return $this->belongsTo(StaffAccount::class, 'assessed_by_staff_id');
    }
}
