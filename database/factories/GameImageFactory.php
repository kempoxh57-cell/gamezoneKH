<?php

namespace Database\Factories;

use App\Models\Game;
use App\Models\GameImage;
use Illuminate\Database\Eloquent\Factories\Factory;

class GameImageFactory extends Factory
{
    protected $model = GameImage::class;

    public function definition(): array
    {
        return ['game_id' => Game::factory(), 'path' => '/art/1.webp'];
    }
}
