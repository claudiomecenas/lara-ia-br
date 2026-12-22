<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Guards the routes that only exist on the central domain: with a company started the answer is 404. It is the
 * opposite of `EnsureTenant` and, like it, runs before the session starts, so no session is opened in the
 * database of a company for a route that is not of the company.
 */
class EnsureCentral
{
    /**
     * @param  Closure(Request): Response  $next
     *
     * @throws NotFoundHttpException
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (tenancy()->initialized) {
            abort(404);
        }

        return $next($request);
    }
}
