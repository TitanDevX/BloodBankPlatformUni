<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BloodComponent extends Model
{
    use HasFactory;

    protected $table = 'blood_components';

    protected $dateFormat = 'Y-m-d H:i:s.u';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'volume_ml' => 'decimal:4',
            'expires_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'released_at' => 'immutable_datetime',
        ];
    }

    public function donation(): BelongsTo
    {
        return $this->belongsTo(Donation::class, 'donation_id');
    }

    public function bloodUnit(): BelongsTo
    {
        return $this->belongsTo(BloodUnit::class, 'blood_unit_id');
    }

    public function allocation(): HasOne
    {
        return $this->hasOne(RequestAllocation::class, 'blood_component_id');
    }

    public function disposal(): HasOne
    {
        return $this->hasOne(ComponentDisposal::class, 'blood_component_id');
    }
}
