<?php

namespace App\Actions\Tenants;

use App\Support\TenantSettings;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Sets the timezone the people of the started company read dates in. Storage stays in UTC.
 *
 * Only an existing IANA identifier is accepted, written exactly as the list has it ("America/Manaus"):
 * abbreviations, offsets and other spellings are refused, and a refusal changes nothing.
 */
class SetDisplayTimezone
{
    /**
     * @return string the timezone stored
     *
     * @throws InvalidArgumentException when the timezone does not exist; nothing is stored then
     * @throws \RuntimeException outside of a company
     */
    public function handle(string $timezone): string
    {
        $timezone = trim($timezone);

        if (! self::exists($timezone)) {
            throw new InvalidArgumentException("O fuso \"{$timezone}\" não existe. Use um identificador IANA, como America/Sao_Paulo ou America/Manaus.");
        }

        TenantSettings::setDisplayTimezone($timezone);

        return $timezone;
    }

    /**
     * Whether the text is an identifier of the IANA list, in its own spelling.
     */
    public static function exists(string $timezone): bool
    {
        return in_array($timezone, DateTimeZone::listIdentifiers(), true);
    }
}
