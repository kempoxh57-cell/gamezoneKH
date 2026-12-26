<?php

namespace Database\Factories;

use App\Models\GameKey;
use App\Models\GamePlatform;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class GameKeyFactory extends Factory
{
    protected $model = GameKey::class;

    public function definition(): array
    {
        return ['game_platform_id' => GamePlatform::factory(), 'code' => 'DEMO-'.Str::random(16)];
    }
}
