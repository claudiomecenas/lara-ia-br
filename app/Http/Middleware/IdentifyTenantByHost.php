<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\TenantUrl;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Decides, from the host alone, which company a request belongs to. It is the first global middleware:
 * the central domain goes on with no company; the host of a ready company starts that company; any other
 * host (unknown subdomain, company that is not ready) is a 404 on every path, before session and routing.
 *
 * The health route is the one exception: it answers on any host, with no company and without looking for one,
 * so a monitor that knows no subdomain can use it.
 *
 * The company is found by its subdomain, which is its id, under config('tenancy.product_domain').
 */
class IdentifyTenantByHost
{
    private const string HEALTH_PATH = '/up';

    /**
     * @param  Closure(Request): Response  $next
     *
     * @throws NotFoundHttpException
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->getPathInfo() === self::HEALTH_PATH) {
            if (tenancy()->initialized) {
                tenancy()->end();
            }

            return $next($request);
        }

        $host = strtolower($request->getHost());

        if ($this->isCentral($host)) {
            if (tenancy()->initialized) {
                tenancy()->end();
            }

            return $next($request);
        }

        $tenant = $this->readyTenantOf($host);

        if ($tenant === null) {
            if (tenancy()->initialized) {
                tenancy()->end();
            }

            abort(404);
        }

        tenancy()->initialize($tenant);

        return $next($request);
    }

    private function isCentral(string $host): bool
    {
        return $host === TenantUrl::productDomain();
    }

    private function readyTenantOf(string $host): ?Tenant
    {
        $suffix = '.'.TenantUrl::productDomain();

        if (! str_ends_with($host, $suffix)) {
            return null;
        }

        $subdomain = substr($host, 0, -strlen($suffix));

        // One label only: a host deeper than "subdomain.product-domain" is nobody's.
        if (preg_match('/\A[a-z0-9-]+\z/', $subdomain) !== 1) {
            return null;
        }

        return Tenant::query()->ready()->find($subdomain);
    }
}
