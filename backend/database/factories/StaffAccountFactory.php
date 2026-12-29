<?php

namespace Database\Factories;

use App\Models\StaffAccount;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

class StaffAccountFactory extends Factory
{
    protected $model = StaffAccount::class;

    public function definition(): array
    {
        return ['name' => fake()->name(), 'email' => fake()->unique()->safeEmail(), 'password_hash' => Hash::make('synthetic-test-only'), 'active' => true, 'created_at' => now()];
    }
}
