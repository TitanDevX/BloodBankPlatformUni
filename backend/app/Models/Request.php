<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Request extends Model
{
    use HasFactory;

    protected $table = 'requests';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'needed_by_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'matched_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'rejected_at' => 'immutable_datetime',
        ];
    }

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class, 'hospital_id');
    }

    public function submittedByStaff(): BelongsTo
    {
        return $this->belongsTo(StaffAccount::class, 'submitted_by_staff_id');
    }

    public function addressedBank(): BelongsTo
    {
        return $this->belongsTo(BloodBank::class, 'addressed_bank_id');
    }

    public function acceptedBank(): BelongsTo
    {
        return $this->belongsTo(BloodBank::class, 'accepted_bank_id');
    }

    public function acceptedByStaff(): BelongsTo
    {
        return $this->belongsTo(StaffAccount::class, 'accepted_by_staff_id');
    }

    public function rejectedByStaff(): BelongsTo
    {
        return $this->belongsTo(StaffAccount::class, 'rejected_by_staff_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(RequestAllocation::class, 'request_id');
    }
}
