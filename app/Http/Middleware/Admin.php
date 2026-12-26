<?php

namespace App\Http\Middleware;

class Admin
{
    public function handle($request, \Closure $next)
    {
        if (! $request->user()?->isAdmin()) {
            if ($request->isMethod('get') && $request->is('admin') && ! $request->expectsJson()) {
                return response()->view('admin.switch', [], 403);
            }
            abort(403);
        }
        $response = $next($request);
        if (! $request->isMethod('get') && $response->getStatusCode() < 400 && ! session()->has('errors')) {
            $request->user()->activities()->create(['action' => $request->method(), 'subject' => $request->path()]);
        }

        return $response;
    }
}
