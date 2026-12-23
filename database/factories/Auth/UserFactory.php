<?php

namespace Rivet\Database\Factories\Auth;

use Illuminate\Database\Eloquent\Factories\Factory;

class UserFactory extends Factory
{
    public function modelName(): string
    {
        return config('crud.user_model');
    }

    public function definition(): array
    {
        return [
            'login' => fake()->unique()->safeEmail(),
            'email' => fake()->safeEmail(),
            'email_verified_at' => now(),
            'password' => null,
        ];
    }

    public function unverified(): static
    {
        return $this->state(['email_verified_at' => null]);
    }
}
