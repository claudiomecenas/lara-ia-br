<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate of the server-to-server integrations (n8n): no logged user, the caller proves it is the
 * n8n with the shared secret in `X-Integration-Secret`. Without a configured secret the routes
 * do not exist (404).
 */
class EnsureIntegrationSecret
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.n8n.secret');

        abort_if($secret === '', 404);

        abort_unless(
            hash_equals($secret, (string) $request->header('X-Integration-Secret')),
            401,
            'Segredo de integração inválido.',
        );

        return $next($request);
    }
}
