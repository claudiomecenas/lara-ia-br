<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;
use SensitiveParameter;

/**
 * The configurations of the started company, kept in the `settings` table of its own database.
 *
 * Every read goes to the database of the company started at that moment: nothing is kept between requests,
 * so a secret never reaches the cache and a change is valid on the next read. Outside of a company there is
 * no configuration: the secret is absent and the timezone is the default.
 */
final class TenantSettings
{
    public const string INTEGRATION_SECRET = 'integration_secret';

    public const string DISPLAY_TIMEZONE = 'display_timezone';

    public const string DEFAULT_DISPLAY_TIMEZONE = 'America/Sao_Paulo';

    /**
     * The secret the n8n sends in `X-Integration-Secret` to the API of this company, or null when the company
     * has none. A value the application key cannot read counts as no secret.
     */
    public static function integrationSecret(): ?string
    {
        $stored = self::read(self::INTEGRATION_SECRET);

        if ($stored === null) {
            return null;
        }

        try {
            $secret = Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null;
        }

        return $secret === '' ? null : $secret;
    }

    /**
     * Stores the secret encrypted at rest with the application key. Null or an empty text removes it, which
     * turns the API of this company off.
     */
    public static function setIntegrationSecret(#[SensitiveParameter] ?string $secret): void
    {
        if ($secret === null || $secret === '') {
            self::forget(self::INTEGRATION_SECRET);

            return;
        }

        self::write(self::INTEGRATION_SECRET, Crypt::encryptString($secret));
    }

    /**
     * The timezone the people of this company read dates in.
     */
    public static function displayTimezone(): string
    {
        $timezone = self::read(self::DISPLAY_TIMEZONE);

        return $timezone === null || $timezone === '' ? self::DEFAULT_DISPLAY_TIMEZONE : $timezone;
    }

    public static function setDisplayTimezone(string $timezone): void
    {
        self::write(self::DISPLAY_TIMEZONE, $timezone);

        LocalTime::forgetTimezone();
    }

    private static function read(string $key): ?string
    {
        if (! tenancy()->initialized) {
            return null;
        }

        $value = Setting::query()->where('key', $key)->value('value');

        return is_string($value) ? $value : null;
    }

    private static function write(string $key, string $value): void
    {
        self::ensureTenant();

        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }

    private static function forget(string $key): void
    {
        self::ensureTenant();

        Setting::query()->where('key', $key)->delete();
    }

    /**
     * @throws RuntimeException outside of a company, where there is no `settings` table to write to
     */
    private static function ensureTenant(): void
    {
        if (! tenancy()->initialized) {
            throw new RuntimeException('Nenhuma empresa iniciada para gravar a configuração.');
        }
    }
}
