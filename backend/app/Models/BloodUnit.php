<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BloodUnit extends Model
{
    use HasFactory;

    protected $table = 'blood_units';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'volume_ml' => 'decimal:4',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'quarantined_at' => 'immutable_datetime',
            'separated_at' => 'immutable_datetime',
        ];
    }

    public function donation(): BelongsTo
    {
        return $this->belongsTo(Donation::class, 'donation_id');
    }

    public function startedByStaff(): BelongsTo
    {
        return $this->belongsTo(StaffAccount::class, 'started_by_staff_id');
    }

    public function completedByStaff(): BelongsTo
    {
        return $this->belongsTo(StaffAccount::class, 'completed_by_staff_id');
    }

    public function separatedByStaff(): BelongsTo
    {
        return $this->belongsTo(StaffAccount::class, 'separated_by_staff_id');
    }

    public function components(): HasMany
    {
        return $this->hasMany(BloodComponent::class, 'blood_unit_id');
    }

    public function samples(): HasMany
    {
        return $this->hasMany(DonationSample::class, 'blood_unit_id');
    }
}
