<?php

namespace Database\Factories;

use App\Models\Game;
use App\Models\GamePlatform;
use App\Models\Platform;
use Illuminate\Database\Eloquent\Factories\Factory;

class GamePlatformFactory extends Factory
{
    protected $model = GamePlatform::class;

    public function definition(): array
    {
        return ['platform_id' => Platform::factory(), 'game_id' => Game::factory()];
    }
}
