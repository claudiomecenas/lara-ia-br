<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Guards the routes that only exist inside a company (panel, files, Livewire, realtime authorization, API):
 * with no company started the answer is 404. It runs before the session starts, because the central
 * database has no sessions table.
 */
class EnsureTenant
{
    /**
     * @param  Closure(Request): Response  $next
     *
     * @throws NotFoundHttpException
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! tenancy()->initialized) {
            abort(404);
        }

        return $next($request);
    }
}
