<?php

namespace Rivet\Database\Factories\Dictionaries;

use Illuminate\Database\Eloquent\Factories\Factory;
use Rivet\Data\Models\Dictionaries\Taxonomy;
use Rivet\Data\Models\Dictionaries\TaxonomyValue;

class TaxonomyValueFactory extends Factory
{
    protected $model = TaxonomyValue::class;

    public function definition(): array
    {
        return [
            'uid' => fake()->unique()->slug(3),
            'value' => fake()->word(),
            'taxonomy_id' => Taxonomy::factory(),
        ];
    }
}
