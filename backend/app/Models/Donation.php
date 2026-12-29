<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Donation extends Model
{
    use HasFactory;

    protected $table = 'donations';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'registered_at' => 'immutable_datetime',
        ];
    }

    public function donorProfile(): BelongsTo
    {
        return $this->belongsTo(DonorProfile::class, 'donor_profile_id');
    }

    public function bloodBank(): BelongsTo
    {
        return $this->belongsTo(BloodBank::class, 'blood_bank_id');
    }

    public function registeredByStaff(): BelongsTo
    {
        return $this->belongsTo(StaffAccount::class, 'registered_by_staff_id');
    }

    public function components(): HasMany
    {
        return $this->hasMany(BloodComponent::class, 'donation_id');
    }

    public function assessment(): HasOne
    {
        return $this->hasOne(AssessmentResult::class, 'donation_id');
    }

    public function bloodUnit(): HasOne
    {
        return $this->hasOne(BloodUnit::class, 'donation_id');
    }

    public function samples(): HasMany
    {
        return $this->hasMany(DonationSample::class, 'donation_id');
    }

    public function laboratoryResult(): HasOne
    {
        return $this->hasOne(LabTestResult::class, 'donation_id');
    }
}
