<?php

namespace App\Http\Middleware;

use Illuminate\Support\Facades\Auth;

class StoreSession
{
    public function handle($request, \Closure $next)
    {
        app()->setLocale(session('locale', 'en'));
        $user = $request->user();
        if ($user && (! $user->active || ($user->isLocalDemo() && ! app()->environment('local')))) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')->withErrors(['account' => 'Your account is suspended.']);
        }
        $response = $next($request);
        if ($request->user()) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        if (! $response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }

        return $response;
    }
}
