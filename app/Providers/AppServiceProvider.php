<?php

namespace App\Providers;

require_once app_path('helpers.php');

use App\Models\Setting;
use App\Services\BakongKhqr;
use App\Services\Basket;
use App\Services\DemoKhqr;
use App\Services\PaymentGateway;
use App\Services\PayWay;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PaymentGateway::class, function () {
            if (DemoKhqr::enabled()) {
                return new DemoKhqr;
            }

            return config('payments.provider') === 'bakong' ? new BakongKhqr : new PayWay;
        });
    }

    public function boot(): void
    {
        View::composer(['layout', 'admin.layout'], function ($view) {
            $view->with('site', Setting::pluck('value', 'name'));
            if ($view->name() === 'layout') {
                $view->with('basket', app(Basket::class)->summary());
            }
        });
        View::composer(['home', 'store', 'detail', 'catalog', 'wishlist', 'account', 'order'], function ($view) {
            $user = auth()->user();
            $view->with('favorites', $user?->wishlist()->pluck('game_id')->all() ?? [])
                ->with('ownedGameIds', $user?->ownedGameIds() ?? []);
        });
    }
}
