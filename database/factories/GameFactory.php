<?php

namespace Database\Factories;

use App\Models\Game;
use Illuminate\Database\Eloquent\Factories\Factory;

class GameFactory extends Factory
{
    protected $model = Game::class;

    public function definition(): array
    {
        return ['title' => fake()->unique()->words(3, true), 'slug' => fake()->unique()->slug(), 'summary' => fake()->sentence(), 'description' => fake()->paragraph(), 'developer' => 'Lotus', 'publisher' => 'Lotus', 'region' => 'Global', 'release_date' => today(), 'cover' => '/art/0.webp', 'banner' => '/art/h0.webp', 'price' => 1999, 'discount' => 10, 'active' => true];
    }
}
