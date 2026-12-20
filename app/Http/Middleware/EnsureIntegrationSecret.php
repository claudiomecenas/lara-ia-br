<?php

namespace App\Http\Middleware;

use App\Support\TenantSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate of the server-to-server integrations (n8n): no logged user, the caller proves it is the
 * n8n with the secret of the company in `X-Integration-Secret`. The secret is a configuration of the
 * company of the host, read from its own database on every request (never from the environment, never
 * from a cache): the secret of another company is a wrong secret here. A company without a secret has no
 * such routes (404).
 */
class EnsureIntegrationSecret
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) TenantSettings::integrationSecret();

        abort_if($secret === '', 404);

        abort_unless(
            hash_equals($secret, (string) $request->header('X-Integration-Secret')),
            401,
            'Segredo de integração inválido.',
        );

        return $next($request);
    }
}
