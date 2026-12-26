<?php

// This private browser fixture must never be part of the public store seeder.
use App\Models\Game;
use App\Models\Platform;
use Database\Seeders\DemoDownloadSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('local') || ! str_starts_with(DB::connection()->getDatabaseName(), 'gamezone_kh_qa_')
    || env('PAYMENT_MODE') !== 'test' || ! env('PRIVATE_STORAGE_ROOT')) {
    throw new RuntimeException('Use a dedicated local QA database and private storage with test payments.');
}

$game = Game::factory()->create(['title' => 'Ashen Crown', 'slug' => 'ashen-crown', 'cover' => '/art/1.webp',
    'banner' => '/art/h1.webp', 'price' => 4999, 'discount' => 35]);
$variant = $game->variants()->create(['platform_id' => Platform::whereName('Steam')->firstOrFail()->id]);
$variant->keys()->create(['code' => 'DEMO-'.Str::upper(Str::random(16))]);
$zipGame = Game::factory()->create(['title' => 'Neon Ronin', 'slug' => 'neon-ronin', 'price' => 100,
    'discount' => 0, 'version' => '1.0.0', 'delivery_type' => 'zip']);
$zipGame->variants()->create(['platform_id' => $variant->platform_id]);
(new DemoDownloadSeeder)->run();
