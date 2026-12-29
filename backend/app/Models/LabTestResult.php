<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class LabTestResult extends Model
{
    use HasFactory;

    protected $table = 'lab_test_results';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'results' => 'array',
            'requires_follow_up' => 'boolean',
            'recorded_at' => 'immutable_datetime',
            'finalized_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    public function donation(): BelongsTo
    {
        return $this->belongsTo(Donation::class, 'donation_id');
    }

    public function recordedByStaff(): BelongsTo
    {
        return $this->belongsTo(StaffAccount::class, 'recorded_by_staff_id');
    }

    public function samples(): BelongsToMany
    {
        return $this->belongsToMany(DonationSample::class, 'lab_test_result_samples', 'lab_test_result_id', 'donation_sample_id')
            ->withPivot('donation_id');
    }
}
