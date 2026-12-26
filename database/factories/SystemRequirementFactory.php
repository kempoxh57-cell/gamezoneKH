<?php

namespace Database\Factories;

use App\Models\Game;
use App\Models\SystemRequirement;
use Illuminate\Database\Eloquent\Factories\Factory;

class SystemRequirementFactory extends Factory
{
    protected $model = SystemRequirement::class;

    public function definition(): array
    {
        return ['game_id' => Game::factory(), 'minimum' => array_fill_keys(SystemRequirement::SPECS, 'Basic'), 'recommended' => array_fill_keys(SystemRequirement::SPECS, 'High')];
    }
}
