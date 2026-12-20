<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ties the session to the company of the host. It runs right after the session starts, on the panel and on
 * the `web` group: a new session is marked with the id of the company; a session that carries the id of
 * another company has its login ended and is invalidated, so the request goes on as a visitor's and ends at
 * the login of the company of the host.
 *
 * The session table already lives in the database of each company and the cookie is of the host only; this
 * is the guard that does not depend on where the session is stored, nor on two companies having people with
 * the same id or e-mail.
 */
class BindSessionToTenant
{
    public const string SESSION_KEY = 'tenant_id';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! tenancy()->initialized || ! $request->hasSession()) {
            return $next($request);
        }

        $session = $request->session();
        $tenantId = (string) tenant()?->getTenantKey();
        $boundTo = $session->get(self::SESSION_KEY);

        if ($boundTo !== null && $boundTo !== $tenantId) {
            // The login is ended by dropping the session, never through the guard: the guard would look the
            // id of the session up in this company and touch a person who has nothing to do with it.
            Auth::forgetGuards();
            $session->invalidate();
            $session->regenerateToken();
        }

        $session->put(self::SESSION_KEY, $tenantId);

        return $next($request);
    }
}
