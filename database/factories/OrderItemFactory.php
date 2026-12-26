<?php

namespace Database\Factories;

use App\Models\GamePlatform;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Factories\Factory;

class OrderItemFactory extends Factory
{
    protected $model = OrderItem::class;

    public function definition(): array
    {
        return ['order_id' => Order::factory(), 'game_platform_id' => GamePlatform::factory(), 'title' => 'Test', 'platform' => 'Steam', 'price' => 1000, 'quantity' => 1];
    }
}
