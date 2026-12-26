<?php

namespace Database\Factories;

use App\Models\Coupon;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class CouponFactory extends Factory
{
    protected $model = Coupon::class;

    public function definition(): array
    {
        return ['code' => strtoupper(Str::random(10)), 'percent' => 10, 'expires_at' => now()->addDay(), 'max_uses' => 5];
    }
}
