<?php

namespace App\Http\Middleware;

use App\Models\PlatformUser;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * On the panel of the platform the person signed in is the one of the `platform` guard, for the whole request:
 * the session is stored with the id of that person from the answer of the login on (it is how the sessions of
 * somebody are found and ended), and the password check of each request looks at the right person. It runs
 * before the session starts and also on the Livewire updates of the panel.
 */
class UsePlatformGuard
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        Auth::shouldUse(PlatformUser::GUARD);

        return $next($request);
    }
}
