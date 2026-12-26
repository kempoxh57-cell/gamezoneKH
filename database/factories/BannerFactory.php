<?php

namespace Database\Factories;

use App\Models\Banner;
use App\Models\Game;
use Illuminate\Database\Eloquent\Factories\Factory;

class BannerFactory extends Factory
{
    protected $model = Banner::class;

    public function definition(): array
    {
        return ['game_id' => Game::factory(), 'position' => 1];
    }
}
