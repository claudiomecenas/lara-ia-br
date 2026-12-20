<?php

namespace App\Support;

use App\Models\Tenant;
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

        $appUrl = (string) config('app.url');
        $scheme = parse_url($appUrl, PHP_URL_SCHEME);
        $port = parse_url($appUrl, PHP_URL_PORT);

        return (is_string($scheme) && $scheme !== '' ? $scheme : 'http')
            .'://'.self::host($tenant->id)
            .(is_int($port) ? ':'.$port : '');
    }

    public static function productDomain(): string
    {
        return (string) config('tenancy.product_domain');
    }

    private static function current(): ?Tenant
    {
        $tenant = tenant();

        return $tenant instanceof Tenant ? $tenant : null;
    }
}
