<?php

use App\Http\Middleware\Admin;
use App\Http\Middleware\StoreSession;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [StoreSession::class]);
        $middleware->alias(['admin' => Admin::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()->isAdmin() ? '/admin' : '/account');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'codes', 'credential', 'google_client_id']);
        $exceptions->render(function (HttpExceptionInterface $error, Request $request) {
            if (! $request->routeIs('downloads.file') || ! $request->isMethod('GET') || $request->expectsJson()) {
                return null;
            }

            $status = $error->getStatusCode();
            if (! in_array($status, [403, 404, 416, 503], true)) {
                return null;
            }

            return response()->view('download-error', compact('status'), $status, $error->getHeaders() + [
                'Cache-Control' => 'private, no-store',
                'Referrer-Policy' => 'no-referrer',
            ]);
        });
    })->create();
