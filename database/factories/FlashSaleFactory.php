<?php

namespace Database\Factories;

use App\Models\FlashSale;
use App\Models\Game;
use Illuminate\Database\Eloquent\Factories\Factory;

class FlashSaleFactory extends Factory
{
    protected $model = FlashSale::class;

    public function definition(): array
    {
        return ['game_id' => Game::factory(), 'percent' => 50, 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour()];
    }
}
