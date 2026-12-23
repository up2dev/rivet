<?php

namespace Rivet\Database\Factories\Auth;

use Illuminate\Database\Eloquent\Factories\Factory;
use Rivet\Data\Models\Auth\Permission;
use Rivet\Data\Models\Dictionaries\Types\PermissionType;

class PermissionFactory extends Factory
{
    protected $model = Permission::class;

    public function definition(): array
    {
        return [
            'uid' => fake()->unique()->slug(3),
            'name' => fake()->words(3, true),
            'permission_type_id' => PermissionType::factory(),
        ];
    }
}
