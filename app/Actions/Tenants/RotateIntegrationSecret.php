<?php

namespace App\Actions\Tenants;

use App\Support\TenantSettings;
use Illuminate\Support\Str;

/**
 * Gives the started company a new API secret, the one the n8n sends in `X-Integration-Secret`.
 *
 * The new secret takes the place of the old one in the same write: there is no moment with two valid secrets,
 * and the old one stops being accepted on the next request. It is stored encrypted and its text exists only
 * in what this returns: whoever calls shows it once and never writes it to the log.
 */
class RotateIntegrationSecret
{
    public const int SECRET_LENGTH = 64;

    /**
     * @return string the new secret, in text, this one time
     *
     * @throws \RuntimeException outside of a company
     */
    public function handle(): string
    {
        $secret = Str::random(self::SECRET_LENGTH);

        TenantSettings::setIntegrationSecret($secret);

        return $secret;
    }
}
