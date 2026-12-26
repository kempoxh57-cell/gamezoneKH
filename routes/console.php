<?php

use App\Models\Game;
use App\Models\Order;
use App\Models\User;
use App\Services\Fulfillment;
use Database\Seeders\RealGameSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('games:import-real', function () {
    app(RealGameSeeder::class)->run();
    $this->info(Game::whereNotNull('catalog_key')->count().' publisher listings in the catalog.');
})->purpose('Import missing PC listings and archive the original local demo catalog.');

Schedule::call(fn () => Fulfillment::expire())->everyMinute()->name('expire-reservations')->withoutOverlapping();

Artisan::command('payments:sync', function (Fulfillment $payments) {
    Order::where('status', 'pending')
        ->whereHas('payment', fn ($q) => $q->whereIn('provider', ['payway', 'bakong'])->whereNotNull('qr_payload'))
        ->with('payment')->chunkById(50, function ($orders) use ($payments) {
            foreach ($orders as $order) {
                try {
                    $payments->check($order);
                } catch (Throwable $error) {
                    report($error);
                }
            }
        });
})->purpose('Reconcile pending PayWay transactions even after the customer closes checkout.');

Schedule::command('payments:sync')->everyMinute()->withoutOverlapping();

Artisan::command('store:promote {email}', function () {
    $user = User::whereEmail($this->argument('email'))->whereNotNull('email_verified_at')->firstOrFail();
    $user->role = 'admin';
    $user->save();
    $this->info('Administrator enabled.');
});
