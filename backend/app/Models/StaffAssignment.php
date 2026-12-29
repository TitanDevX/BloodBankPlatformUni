<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffAssignment extends Model
{
    use HasFactory;

    protected $table = 'staff_assignments';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'immutable_datetime',
            'removed_at' => 'immutable_datetime',
        ];
    }

    public function staffAccount(): BelongsTo
    {
        return $this->belongsTo(StaffAccount::class, 'staff_account_id');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function bloodBank(): BelongsTo
    {
        return $this->belongsTo(BloodBank::class, 'blood_bank_id');
    }

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class, 'hospital_id');
    }

    public function assignedByStaff(): BelongsTo
    {
        return $this->belongsTo(StaffAccount::class, 'assigned_by_staff_id');
    }

    public function removedByStaff(): BelongsTo
    {
        return $this->belongsTo(StaffAccount::class, 'removed_by_staff_id');
    }
}
