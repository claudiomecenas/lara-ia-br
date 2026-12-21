<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;
use RuntimeException;
use SensitiveParameter;

/**
 * The configurations of the started company, kept in the `settings` table of its own database.
 *
 * Every read goes to the database of the company started at that moment: nothing is kept between requests,
 * so a secret never reaches the cache and a change is valid on the next read. Outside of a company there is
 * no configuration: the secrets and the WhatsApp credentials are absent and the timezone is the default.
 */
final class TenantSettings
{
    public const string INTEGRATION_SECRET = 'integration_secret';

    public const string DISPLAY_TIMEZONE = 'display_timezone';

    public const string DEFAULT_DISPLAY_TIMEZONE = 'America/Sao_Paulo';

    public const string WHATSAPP_BUSINESS_ACCOUNT_ID = 'whatsapp_business_account_id';

    public const string WHATSAPP_ACCESS_TOKEN = 'whatsapp_token';

    public const string WHATSAPP_APP_SECRET = 'whatsapp_app_secret';

    public const string WHATSAPP_VERIFY_TOKEN = 'whatsapp_verify_token';

    /** Name of the field of the WhatsApp account, as the settings screen shows it. */
    public const string WHATSAPP_BUSINESS_ACCOUNT_ID_LABEL = 'Identificador da conta do WhatsApp';

    /** Name of the field of the WhatsApp token, as the settings screen shows it. */
    public const string WHATSAPP_ACCESS_TOKEN_LABEL = 'Token de acesso';

    /**
     * The secret the n8n sends in `X-Integration-Secret` to the API of this company, or null when the company
     * has none. A value the application key cannot read counts as no secret.
     */
    public static function integrationSecret(): ?string
    {
        return self::readEncrypted(self::INTEGRATION_SECRET);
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

    /**
     * The identifier of the WhatsApp account of this company at Meta, or null when none was stored.
     */
    public static function whatsappBusinessAccountId(): ?string
    {
        return self::readFilled(self::WHATSAPP_BUSINESS_ACCOUNT_ID);
    }

    public static function setWhatsappBusinessAccountId(string $businessAccountId): void
    {
        self::writeFilled(self::WHATSAPP_BUSINESS_ACCOUNT_ID, $businessAccountId);
    }

    /**
     * The access token this company sends to Meta, or null when it has none. A value the application key
     * cannot read counts as no token.
     */
    public static function whatsappToken(): ?string
    {
        return self::readEncrypted(self::WHATSAPP_ACCESS_TOKEN);
    }

    /**
     * Stores the access token encrypted at rest with the application key. There is no way to remove it:
     * a token is only ever replaced by another.
     */
    public static function setWhatsappToken(#[SensitiveParameter] string $token): void
    {
        self::writeFilled(self::WHATSAPP_ACCESS_TOKEN, $token, encrypted: true);
    }

    /**
     * The secret of the Meta application that signs the webhooks of this company, or null when it has none.
     * A value the application key cannot read counts as no secret.
     */
    public static function whatsappAppSecret(): ?string
    {
        return self::readEncrypted(self::WHATSAPP_APP_SECRET);
    }

    /**
     * Stores the application secret encrypted at rest with the application key. Replaced, never removed.
     */
    public static function setWhatsappAppSecret(#[SensitiveParameter] string $appSecret): void
    {
        self::writeFilled(self::WHATSAPP_APP_SECRET, $appSecret, encrypted: true);
    }

    /**
     * The code Meta sends back in `hub.verify_token` when it confirms the webhook of this company, or null
     * while none was generated.
     */
    public static function whatsappVerifyToken(): ?string
    {
        return self::readFilled(self::WHATSAPP_VERIFY_TOKEN);
    }

    public static function setWhatsappVerifyToken(#[SensitiveParameter] string $verifyToken): void
    {
        self::writeFilled(self::WHATSAPP_VERIFY_TOKEN, $verifyToken);
    }

    /**
     * A value stored as plain text; an empty one counts as absent.
     */
    private static function readFilled(string $key): ?string
    {
        $value = self::read($key);

        return $value === '' ? null : $value;
    }

    /**
     * A value stored encrypted; one the application key cannot read, or an empty one, counts as absent.
     */
    private static function readEncrypted(string $key): ?string
    {
        $stored = self::read($key);

        if ($stored === null) {
            return null;
        }

        try {
            $value = Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null;
        }

        return $value === '' ? null : $value;
    }

    /**
     * Writes a value that only makes sense filled in: an empty text would erase what is stored, so it is refused.
     *
     * @throws InvalidArgumentException when the value is empty (the message never carries the value)
     */
    private static function writeFilled(string $key, #[SensitiveParameter] string $value, bool $encrypted = false): void
    {
        self::ensureTenant();

        if ($value === '') {
            throw new InvalidArgumentException("A configuração {$key} não pode ficar vazia.");
        }

        self::write($key, $encrypted ? Crypt::encryptString($value) : $value);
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
