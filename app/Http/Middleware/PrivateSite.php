<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * On a private site guests get no catalog data: the API answers 401, pages return the empty shell with the login screen.
 */
class PrivateSite
{
    public function handle(Request $request, Closure $next): Response
    {
        $api = $request->is('api/*');
        if (! config('cinema.private') || $request->user($api ? 'sanctum' : 'web')) {
            return $next($request);
        }

        return $api ? throw new AuthenticationException : response()->view('welcome', ['noindex' => true]);
    }
}
