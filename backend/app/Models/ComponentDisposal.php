<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComponentDisposal extends Model
{
    use HasFactory;

    protected $table = 'component_disposals';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'disposed_at' => 'immutable_datetime',
        ];
    }

    public function bloodComponent(): BelongsTo
    {
        return $this->belongsTo(BloodComponent::class, 'blood_component_id');
    }

    public function disposedByStaff(): BelongsTo
    {
        return $this->belongsTo(StaffAccount::class, 'disposed_by_staff_id');
    }
}
