<?php

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Support\Facades\URL;
use RuntimeException;

/**
 * The address of a company: "subdomain.product-domain", with the scheme and the port of APP_URL.
 * The product domain comes only from config('tenancy.product_domain').
 */
class TenantUrl
{
    /**
     * The host a company answers on.
     */
    public static function host(string $subdomain): string
    {
        return $subdomain.'.'.self::productDomain();
    }

    /**
     * The base of a company's URLs (scheme, host and port, no trailing slash).
     * Without a company given, the started one is used.
     */
    public static function base(?Tenant $tenant = null): string
    {
        $tenant ??= self::current();

        if ($tenant === null) {
            throw new RuntimeException('Nenhuma empresa iniciada para montar o endereço.');
        }

        return self::origin(self::host($tenant->id));
    }

    /**
     * The base of the central domain's URLs: the bare product domain, with the scheme and the port of APP_URL.
     */
    public static function central(): string
    {
        return self::origin(self::productDomain());
    }

    /**
     * Makes every URL generated from here on start with the base of the company. Used when a company is
     * started outside of an HTTP request (worker, schedule, command), where there is no host to follow.
     */
    public static function forceAsRoot(Tenant $tenant): void
    {
        $base = self::base($tenant);

        URL::useOrigin($base);
        URL::forceScheme((string) parse_url($base, PHP_URL_SCHEME));
    }

    /**
     * Gives the URL generator back its own root: the one of APP_URL outside of a request.
     */
    public static function releaseRoot(): void
    {
        URL::useOrigin(null);
        URL::forceScheme(null);
    }

    public static function productDomain(): string
    {
        return (string) config('tenancy.product_domain');
    }

    /**
     * The given host with the scheme and the port of APP_URL, no trailing slash.
     */
    private static function origin(string $host): string
    {
        $appUrl = (string) config('app.url');
        $scheme = parse_url($appUrl, PHP_URL_SCHEME);
        $port = parse_url($appUrl, PHP_URL_PORT);

        return (is_string($scheme) && $scheme !== '' ? $scheme : 'http')
            .'://'.$host
            .(is_int($port) ? ':'.$port : '');
    }

    private static function current(): ?Tenant
    {
        $tenant = tenant();

        return $tenant instanceof Tenant ? $tenant : null;
    }
}
