<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DonorProfile extends Model
{
    use HasFactory;

    protected $table = 'donor_profiles';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'immutable_date:Y-m-d',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function donations(): HasMany
    {
        return $this->hasMany(Donation::class, 'donor_profile_id');
    }
}
