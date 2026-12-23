<?php

namespace Rivet\Database\Factories\Storage;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Rivet\Data\Models\Storage\File;
use Rivet\Data\Models\Storage\Media;

class FileFactory extends Factory
{
    protected $model = File::class;

    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'token' => Str::random(40),
            'extension' => 'txt',
            'size' => 0,
            'media_id' => Media::factory(),
        ];
    }
}
