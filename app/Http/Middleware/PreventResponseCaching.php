<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells the browser to keep no copy of the page: a page that showed something once does not come back with the
 * "back" button, nor after the person leaves.
 */
class PreventResponseCaching
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
