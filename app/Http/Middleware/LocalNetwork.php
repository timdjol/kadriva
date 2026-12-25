<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a TV or a phone open the development site by the computer's address in the home network.
 */
class LocalNetwork
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = $request->getHost();
        $isPrivateAddress = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            && ! str_starts_with($host, '127.')
            && ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE);

        if (app()->environment('local') && $isPrivateAddress) {
            // Sign-in by cookie works only on listed hosts, and the router may change the address any day.
            config(['sanctum.stateful' => [...config('sanctum.stateful'), $request->getHttpHost()]]);
            // The Vite dev server listens on this computer only, so other devices get the built files.
            Vite::useHotFile(storage_path('framework/no-vite-dev-server'));
        }

        return $next($request);
    }
}
