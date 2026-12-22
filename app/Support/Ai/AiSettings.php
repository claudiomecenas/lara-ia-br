<?php

namespace App\Support\Ai;

use App\Support\TenantSettings;

/**
 * The configuration of the AI for the code that must not know there is more than one company. Only delegates.
 */
final class AiSettings
{
    public static function current(): AiConfiguration
    {
        return TenantSettings::aiConfiguration();
    }

    /**
     * The name the AI answers by.
     */
    public static function name(): string
    {
        return self::current()->name;
    }
}
