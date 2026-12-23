<?php

namespace Rivet\Database\Factories\Auth;

use Illuminate\Database\Eloquent\Factories\Factory;
use Rivet\Data\Models\Dictionaries\Types\PermissionType;

class PermissionTypeFactory extends Factory
{
    protected $model = PermissionType::class;

    public function definition(): array
    {
        return [
            'uid' => fake()->unique()->slug(3),
            'name' => fake()->words(3, true),
        ];
    }
}
