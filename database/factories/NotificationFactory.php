<?php

namespace Database\Factories;

use App\Models\Notification;
use App\Models\User;
use App\Notifications\StoreNotice;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class NotificationFactory extends Factory
{
    protected $model = Notification::class;

    public function definition(): array
    {
        return ['id' => (string) Str::uuid(), 'type' => StoreNotice::class, 'notifiable_type' => User::class, 'notifiable_id' => User::factory(), 'data' => ['text' => 'Test', 'link' => '/account']];
    }
}
