<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ties the session to the company of the host, or to the central domain. It runs right after the session
 * starts, on both panels and on the `web` group: a new session is marked with the id of the company, or with
 * `CENTRAL` when no company is started; a session that carries the mark of another side is not taken: the
 * request goes on as a visitor's, with a new session, and ends at the login of the host.
 *
 * The session table already lives in the database of each company and the cookie is of the host only; this
 * is the guard that does not depend on where the session is stored, nor on two sides having people with the
 * same id or e-mail.
 */
class BindSessionToTenant
{
    public const string SESSION_KEY = 'tenant_id';

    /**
     * The mark of a session of the central domain: no company has it, because `@` does not fit in a subdomain.
     */
    public const string CENTRAL = '@central';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }

        $session = $request->session();
        $side = tenancy()->initialized ? (string) tenant()?->getTenantKey() : self::CENTRAL;
        $boundTo = $session->get(self::SESSION_KEY);

        if ($boundTo !== null && $boundTo !== $side) {
            // The login is left behind with the session, never ended through the guard: the guard would look the
            // id of the session up on this side and touch a person who has nothing to do with it.
            Auth::forgetGuards();

            // A new, empty session under a new id. The one presented is left as it is where it is stored: it
            // is still good on the host it was made on, and a request to another host does not end it.
            $session->flush();
            $session->regenerate();
        }

        $session->put(self::SESSION_KEY, $side);

        return $next($request);
    }
}
