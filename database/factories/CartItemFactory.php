<?php

namespace Database\Factories;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\GamePlatform;
use Illuminate\Database\Eloquent\Factories\Factory;

class CartItemFactory extends Factory
{
    protected $model = CartItem::class;

    public function definition(): array
    {
        return ['cart_id' => Cart::factory(), 'game_platform_id' => GamePlatform::factory(), 'quantity' => 1];
    }
}
