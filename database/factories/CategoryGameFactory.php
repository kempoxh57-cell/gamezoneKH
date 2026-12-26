<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\CategoryGame;
use App\Models\Game;
use Illuminate\Database\Eloquent\Factories\Factory;

class CategoryGameFactory extends Factory
{
    protected $model = CategoryGame::class;

    public function definition(): array
    {
        return ['category_id' => Category::factory(), 'game_id' => Game::factory()];
    }
}
