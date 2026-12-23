<?php

namespace Rivet\Database\Factories\Storage;

use Illuminate\Database\Eloquent\Factories\Factory;
use Rivet\Data\Models\Storage\Media;

class MediaFactory extends Factory
{
    protected $model = Media::class;

    public function definition(): array
    {
        return [
            'uid' => fake()->unique()->slug(3),
            'name' => fake()->words(3, true),
            'comments' => fake()->sentence(10),
            'max_chunk' => 100,
            'mimetype' => '*/*',
        ];
    }
}
