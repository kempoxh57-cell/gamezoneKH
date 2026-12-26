<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BannerController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\RemoveAccountController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StoreController;
use App\Services\DemoKhqr;
use Illuminate\Support\Facades\Route;

Route::get('/', [StoreController::class, 'home'])->name('home');
Route::get('/store', [StoreController::class, 'index']);
Route::get('/search', [StoreController::class, 'search'])->middleware('throttle:90,1,search:');
Route::get('/games/{slug}', [StoreController::class, 'detail'])->name('games.show');
Route::post('/games/{game}/download', [LibraryController::class, 'start'])
    ->middleware('throttle:30,1,zip-checkout:')->name('games.download');
Route::post('/subscribe', [StoreController::class, 'subscribe'])->middleware('throttle:6,1,subscribe:');
Route::view('/help', 'help');
Route::get('/locale/{locale}', function (string $locale) {
    abort_unless(in_array($locale, ['km', 'en']), 404);
    session(compact('locale'));

    return back();
});
Route::get('/cart', [CartController::class, 'index']);
Route::post('/cart', [CartController::class, 'update'])->middleware('throttle:90,1,cart:');
Route::post('/coupon', [CartController::class, 'coupon'])->middleware('throttle:15,1,coupon:');

Route::get('/auth/google', [AuthController::class, 'redirectToGoogle'])->middleware('throttle:20,1,google-oauth:')->name('auth.google.redirect');
Route::get('/auth/google/callback', [AuthController::class, 'handleGoogleCallback'])->middleware('throttle:20,1,google-oauth:')->name('auth.google.callback');

Route::middleware('guest')->group(function () {
    Route::post('/auth/google', [AuthController::class, 'google'])->middleware('throttle:12,1,google-login:')->name('auth.google');
    Route::get('/admin/login', fn () => redirect()->route('login'));
    foreach (['login' => 'Log in', 'register' => 'Register', 'forgot-password' => 'Send reset link', 'reset-password' => 'Reset password'] as $mode => $heading) {
        Route::view('/'.$mode.($mode === 'reset-password' ? '/{token}' : ''), 'auth', compact('mode', 'heading'))->name(match ($mode) {
            'reset-password' => 'password.reset','forgot-password' => 'password.request',default => $mode
        });
    }
    foreach (['login' => 'login', 'register' => 'register', 'forgot-password' => 'forgot', 'reset-password' => 'reset'] as $path => $method) {
        Route::post('/'.$path, [AuthController::class, $method])->middleware('throttle:6,1,userAuth:');
    }
});

Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::view('/email/verify', 'auth', ['mode' => 'verify', 'heading' => 'Verify email'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verify'])->middleware(['signed', 'throttle:6,1,verification:'])->name('verification.verify');
    Route::post('/email/verification-notification', [AuthController::class, 'resend'])->middleware('throttle:3,1,resend:')->name('verification.send');
    Route::post('/profile', [AuthController::class, 'profile'])->middleware('throttle:10,1,profile:');
    Route::post('/password', [AuthController::class, 'changePassword'])->middleware('throttle:6,1,password:');
    Route::get('/account/{tab?}', [AccountController::class, 'account'])->whereIn('tab', ['overview', 'library', 'orders', 'payments', 'notifications', 'settings']);
    Route::get('/library', fn () => redirect('/account/library'));
    // Removing a listing does not revoke an existing customer's ownership.
    Route::get('/library/{game}/stats', [LibraryController::class, 'stats'])->withTrashed();
    Route::get('/library/{game}/download', [LibraryController::class, 'generateUrl'])->withTrashed()->middleware('throttle:60,1,download:');
    Route::post('/library/{game}/download-link', [LibraryController::class, 'generateUrl'])->withTrashed()->middleware('throttle:60,1,download:');
    Route::get('/downloads/file/{game}/{user}/{filename?}', [LibraryController::class, 'download'])
        ->withTrashed()->where('filename', '[a-z0-9-]+\.zip')->name('downloads.file');
    Route::get('/wishlist', [CartController::class, 'wishlist']);
    Route::post('/wishlist/{game}', [CartController::class, 'toggle'])->middleware('throttle:60,1,wishlist:');
    Route::middleware('verified')->group(function () {
        Route::post('/account/google', [AuthController::class, 'connectGoogle'])->middleware('throttle:6,1,google-connect:')->name('account.google');
        Route::get('/checkout', [AccountController::class, 'checkout']);
        Route::post('/checkout', [AccountController::class, 'place'])->middleware('throttle:6,1,checkout:');
        Route::get('/orders/{order}', [AccountController::class, 'show']);
        Route::get('/orders/{order}/status', [AccountController::class, 'status'])->middleware('throttle:50,1,payment:');
        Route::get('/orders/{order}/success', [AccountController::class, 'success']);
        if (DemoKhqr::enabled()) {
            Route::post('/orders/{order}/simulate', [AccountController::class, 'simulate'])->middleware('throttle:12,1,demo:');
        }
        Route::get('/orders/{order}/invoice', [AccountController::class, 'invoice']);
        Route::post('/reviews/{game}', [AccountController::class, 'review'])->middleware('throttle:10,1,review:');
        Route::prefix('admin')->middleware('admin')->group(function () {
            Route::get('/trailer-preview', [GameController::class, 'preview'])->middleware('throttle:30,1,trailers:');
            Route::get('/', [ReportController::class, 'overview']);
            Route::get('/reports', [ReportController::class, 'reports']);
            Route::get('/reports/{format}', [ReportController::class, 'download'])->whereIn('format', ['csv', 'pdf']);
            Route::delete('/games/trash/empty', [GameController::class, 'emptyTrash'])->name('admin.games.empty-trash');
            Route::resource('games', GameController::class)->except('show')->names(['destroy' => 'admin.games.destroy']);
            Route::post('/games/{game}/restore', [GameController::class, 'restore'])->name('admin.games.restore');
            Route::delete('/games/{game}/force', [GameController::class, 'forceDestroy'])->name('admin.games.force');
            Route::get('/games/{game}/test-download', [LibraryController::class, 'testDownload'])
                ->name('admin.games.test-download');
            Route::post('/games/{game}/archive', [GameController::class, 'archive']);
            Route::post('/games/{game}/version', [GameController::class, 'uploadVersion'])->name('admin.games.version');
            Route::get('/orders/{order}', [AdminController::class, 'order']);
            Route::post('/orders/{order}/refund', [AdminController::class, 'refund'])->middleware('throttle:30,1,refund:');
            Route::post('/keys/import', [AdminController::class, 'import']);
            Route::delete('/keys/{key}', [AdminController::class, 'removeKey']);
            Route::post('/settings', [AdminController::class, 'settings']);
            Route::post('/users/{user}', [AdminController::class, 'user']);
            Route::get('/users/{user}/remove', [RemoveAccountController::class, 'confirm'])->name('admin.users.remove');
            Route::delete('/users/{user}', [RemoveAccountController::class, 'destroy'])->name('admin.users.destroy');
            Route::post('/reviews/{review}', [AdminController::class, 'review']);
            Route::prefix('banners')->name('admin.banners.')->group(function () {
                Route::get('/', [BannerController::class, 'index'])->name('index');
                Route::post('/save/{id?}', [BannerController::class, 'save'])->whereNumber('id')->name('save');
                Route::post('/{id}/move', [BannerController::class, 'move'])->whereNumber('id')->name('move');
                Route::post('/{banner}/visibility', [BannerController::class, 'visibility'])->name('visibility');
                Route::delete('/delete/{id}', [BannerController::class, 'destroy'])->whereNumber('id')->name('destroy');
            });
            Route::get('/{section}', [AdminController::class, 'index']);
            Route::post('/{section}/save/{id?}', [AdminController::class, 'save']);
            Route::delete('/{section}/delete/{id}', [AdminController::class, 'delete']);
        });
    });
});
