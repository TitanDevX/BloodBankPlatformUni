<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BloodBank extends Model
{
    use HasFactory;

    protected $table = 'blood_banks';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'active' => 'boolean',
        ];
    }

    public function donations(): HasMany
    {
        return $this->hasMany(Donation::class, 'blood_bank_id');
    }

    public function addressedRequests(): HasMany
    {
        return $this->hasMany(Request::class, 'addressed_bank_id');
    }

    public function forecastRuns(): HasMany
    {
        return $this->hasMany(ForecastRun::class, 'blood_bank_id');
    }
}
