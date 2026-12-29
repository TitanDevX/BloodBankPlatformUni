<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class DonationSample extends Model
{
    protected $table = 'donation_samples';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['recorded_at' => 'immutable_datetime'];
    }

    public function donation(): BelongsTo
    {
        return $this->belongsTo(Donation::class, 'donation_id');
    }

    public function bloodUnit(): BelongsTo
    {
        return $this->belongsTo(BloodUnit::class, 'blood_unit_id');
    }

    public function laboratoryResults(): BelongsToMany
    {
        return $this->belongsToMany(LabTestResult::class, 'lab_test_result_samples', 'donation_sample_id', 'lab_test_result_id')
            ->withPivot('donation_id');
    }
}
