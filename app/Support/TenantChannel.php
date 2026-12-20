<?php

namespace App\Support;

use App\Models\Tenant;
use RuntimeException;

/**
 * The private real-time channel of a company: "atendimento.{id of the company}".
 *
 * Every event leaves on the channel of the company started at that moment and every screen listens to the
 * channel of the company of its host. Outside of a company there is no channel: asking for the name throws,
 * so no event ever leaves on a channel that belongs to nobody.
 */
final class TenantChannel
{
    public const string PREFIX = 'atendimento';

    /**
     * The route pattern registered in `routes/channels.php`.
     */
    public const string PATTERN = self::PREFIX.'.{tenant}';

    /**
     * The channel of the started company.
     *
     * @throws RuntimeException outside of a company
     */
    public static function name(): string
    {
        $tenant = tenant();

        if (! tenancy()->initialized || ! $tenant instanceof Tenant) {
            throw new RuntimeException('Nenhuma empresa iniciada para nomear o canal de tempo real.');
        }

        return self::for($tenant);
    }

    public static function for(Tenant $tenant): string
    {
        return self::PREFIX.'.'.$tenant->id;
    }

    /**
     * Whether the given channel parameter is the started company.
     */
    public static function isCurrent(string $tenantId): bool
    {
        $tenant = tenant();

        return tenancy()->initialized && $tenant instanceof Tenant && $tenant->id === $tenantId;
    }
}
