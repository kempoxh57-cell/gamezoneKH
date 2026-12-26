<?php

namespace Database\Factories;

use App\Models\Game;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class ReviewFactory extends Factory
{
    protected $model = Review::class;

    public function definition(): array
    {
        return ['user_id' => User::factory(), 'game_id' => Game::factory(), 'rating' => 5, 'body' => fake()->sentence()];
    }
}
