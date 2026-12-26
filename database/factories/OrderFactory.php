<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        return ['user_id' => User::factory(), 'name' => fake()->name(), 'email' => fake()->safeEmail(), 'reference' => 'DEMO-'.Str::random(10), 'subtotal' => 1000, 'discount' => 0, 'total' => 1000, 'status' => 'pending', 'expires_at' => now()->addMinutes(30)];
    }
}
