<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Game;
use App\Models\Platform;
use App\Models\User;
use App\Support\LocalDemo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            if (app()->environment('local') && ! User::exists() && ! Game::exists()) {
                User::factory()->create(['role' => 'admin', 'name' => 'GameZone Admin'] + LocalDemo::ADMIN);
                User::factory()->create(['name' => 'Dara Sok', 'email' => 'user@gamezone.test', 'password' => 'User123!']);
                Coupon::firstOrCreate(['code' => 'ZONE10'], ['max_uses' => 100, 'percent' => 10, 'expires_at' => now()->addMonths(6)]);
            }
            foreach (explode(',', 'Action,Adventure,Racing,Horror,Survival,Shooting,RPG,Sports,Simulation,Strategy,Open World') as $name) {
                Category::firstOrCreate(compact('name'));
            }
            foreach (['Steam', 'Epic Games', 'EA App', 'Ubisoft Connect', 'Other PC'] as $name) {
                Platform::firstOrCreate(compact('name'));
            }
            $this->call(RealGameSeeder::class);
        });
    }
}
