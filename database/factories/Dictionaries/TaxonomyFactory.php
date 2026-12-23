<?php

namespace Rivet\Database\Factories\Dictionaries;

use Illuminate\Database\Eloquent\Factories\Factory;
use Rivet\Data\Models\Dictionaries\Taxonomy;

class TaxonomyFactory extends Factory
{
    protected $model = Taxonomy::class;

    public function definition(): array
    {
        return [
            'uid' => fake()->unique()->slug(3),
            'name' => fake()->words(3, true),
            'is_ordered' => false,
        ];
    }
}
