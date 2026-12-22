<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Guards the routes that only exist inside a company (panel, files, Livewire, realtime authorization, API):
 * with no company started the answer is 404. Each of these routes declares it: the `web` group does not decide
 * the company, because the Livewire update route is shared with the central domain (there the panel of the
 * component decides, through its persistent middleware). It runs before the session starts (priority list in
 * bootstrap/app.php), so a refused request opens no session on the central domain.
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
