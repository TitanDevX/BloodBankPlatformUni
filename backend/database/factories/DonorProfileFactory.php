<?php

namespace Database\Factories;

use App\Models\DonorProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

class DonorProfileFactory extends Factory
{
    protected $model = DonorProfile::class;

    public function definition(): array
    {
        return ['donor_reference' => fake()->unique()->uuid(), 'full_name' => fake()->name(), 'date_of_birth' => '1990-01-01', 'phone' => 'synthetic-not-a-phone', 'address' => null, 'created_at' => now()];
    }
}
