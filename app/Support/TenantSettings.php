<?php

namespace App\Support;

use App\Enums\AiAddress;
use App\Enums\AiEmoji;
use App\Enums\AiFunction;
use App\Enums\AiReplyLength;
use App\Enums\AiTone;
use App\Models\Setting;
use App\Support\Ai\AiConfiguration;
use BackedEnum;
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
 * no configuration: the secrets and the WhatsApp credentials are absent, and the timezone and the AI are the
 * defaults.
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

    public const string AI_ENABLED = 'ai_enabled';

    public const string AI_NAME = 'ai_name';

    public const string AI_SEGMENT = 'ai_segment';

    public const string AI_STYLE = 'ai_style';

    public const string AI_FUNCTIONS = 'ai_functions';

    public const string AI_HANDOFF_STAGE_ID = 'ai_handoff_stage_id';

    public const string AI_COMPANY_TEXT = 'ai_company_text';

    public const string AI_BUSINESS_HOURS = 'ai_business_hours';

    public const string AI_GOOGLE_REVIEWS_URL = 'ai_google_reviews_url';

    public const string AI_SILENCE_HOURS = 'ai_silence_hours';

    public const string AI_REPLY_ALERT_MINUTES = 'ai_reply_alert_minutes';

    public const string AI_REPLY_ALERT_EMAILS = 'ai_reply_alert_emails';

    /** @var list<string> */
    private const array AI_KEYS = [
        self::AI_ENABLED,
        self::AI_NAME,
        self::AI_SEGMENT,
        self::AI_STYLE,
        self::AI_FUNCTIONS,
        self::AI_HANDOFF_STAGE_ID,
        self::AI_COMPANY_TEXT,
        self::AI_BUSINESS_HOURS,
        self::AI_GOOGLE_REVIEWS_URL,
        self::AI_SILENCE_HOURS,
        self::AI_REPLY_ALERT_MINUTES,
        self::AI_REPLY_ALERT_EMAILS,
    ];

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
     * How the AI of this company is configured, read in one query. A value that is absent, or that cannot be
     * read, counts as the default; outside of a company everything is the default.
     */
    public static function aiConfiguration(): AiConfiguration
    {
        $defaults = AiConfiguration::defaults();

        if (! tenancy()->initialized) {
            return $defaults;
        }

        $stored = array_filter(
            Setting::query()->whereIn('key', self::AI_KEYS)->pluck('value', 'key')->all(),
            fn (mixed $value): bool => is_string($value) && trim($value) !== '',
        );

        $style = self::decodeList($stored[self::AI_STYLE] ?? null);

        return new AiConfiguration(
            enabled: ($stored[self::AI_ENABLED] ?? '0') === '1',
            name: $stored[self::AI_NAME] ?? $defaults->name,
            segment: $stored[self::AI_SEGMENT] ?? $defaults->segment,
            tone: self::enumFrom(AiTone::class, $style['tone'] ?? null) ?? $defaults->tone,
            address: self::enumFrom(AiAddress::class, $style['address'] ?? null) ?? $defaults->address,
            emoji: self::enumFrom(AiEmoji::class, $style['emoji'] ?? null) ?? $defaults->emoji,
            length: self::enumFrom(AiReplyLength::class, $style['length'] ?? null) ?? $defaults->length,
            functions: self::aiFunctions($stored[self::AI_FUNCTIONS] ?? null),
            handoffStageId: self::integerBetween($stored[self::AI_HANDOFF_STAGE_ID] ?? null, 1, PHP_INT_MAX),
            companyText: $stored[self::AI_COMPANY_TEXT] ?? $defaults->companyText,
            businessHours: $stored[self::AI_BUSINESS_HOURS] ?? $defaults->businessHours,
            googleReviewsUrl: $stored[self::AI_GOOGLE_REVIEWS_URL] ?? $defaults->googleReviewsUrl,
            silenceHours: self::integerBetween($stored[self::AI_SILENCE_HOURS] ?? null, AiConfiguration::SILENCE_HOURS_MIN, AiConfiguration::SILENCE_HOURS_MAX) ?? $defaults->silenceHours,
            replyAlertMinutes: self::integerBetween($stored[self::AI_REPLY_ALERT_MINUTES] ?? null, AiConfiguration::ALERT_MINUTES_MIN, AiConfiguration::ALERT_MINUTES_MAX) ?? $defaults->replyAlertMinutes,
            replyAlertEmails: $stored[self::AI_REPLY_ALERT_EMAILS] ?? $defaults->replyAlertEmails,
        );
    }

    /**
     * Stores the configuration of the AI as given, in one statement: all of it or nothing. It does not touch
     * whether the AI is turned on, which only `setAiEnabled()` changes.
     */
    public static function setAiConfiguration(AiConfiguration $configuration): void
    {
        self::ensureTenant();

        $values = [
            self::AI_NAME => $configuration->name,
            self::AI_SEGMENT => (string) $configuration->segment,
            self::AI_STYLE => json_encode([
                'tone' => $configuration->tone->value,
                'address' => $configuration->address->value,
                'emoji' => $configuration->emoji->value,
                'length' => $configuration->length->value,
            ], JSON_THROW_ON_ERROR),
            self::AI_FUNCTIONS => json_encode(array_column($configuration->functions, 'value'), JSON_THROW_ON_ERROR),
            self::AI_HANDOFF_STAGE_ID => (string) $configuration->handoffStageId,
            self::AI_COMPANY_TEXT => $configuration->companyText,
            self::AI_BUSINESS_HOURS => $configuration->businessHours,
            self::AI_GOOGLE_REVIEWS_URL => (string) $configuration->googleReviewsUrl,
            self::AI_SILENCE_HOURS => (string) $configuration->silenceHours,
            self::AI_REPLY_ALERT_MINUTES => (string) $configuration->replyAlertMinutes,
            self::AI_REPLY_ALERT_EMAILS => $configuration->replyAlertEmails,
        ];

        Setting::query()->upsert(
            array_map(fn (string $key, string $value): array => ['key' => $key, 'value' => $value], array_keys($values), $values),
            ['key'],
            ['value'],
        );
    }

    public static function setAiEnabled(bool $enabled): void
    {
        self::write(self::AI_ENABLED, $enabled ? '1' : '0');
    }

    /**
     * @return list<AiFunction>
     */
    private static function aiFunctions(?string $stored): array
    {
        $functions = array_map(
            fn (mixed $value): ?AiFunction => self::enumFrom(AiFunction::class, $value),
            array_values(self::decodeList($stored)),
        );

        return array_values(array_unique(array_filter($functions), SORT_REGULAR));
    }

    /**
     * A value stored as JSON; one that is not a list or an object counts as an empty one.
     *
     * @return array<array-key, mixed>
     */
    private static function decodeList(?string $stored): array
    {
        $decoded = json_decode((string) $stored, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @template TEnum of BackedEnum
     *
     * @param  class-string<TEnum>  $enum
     * @return TEnum|null
     */
    private static function enumFrom(string $enum, mixed $value): ?BackedEnum
    {
        return is_string($value) ? $enum::tryFrom($value) : null;
    }

    private static function integerBetween(?string $stored, int $min, int $max): ?int
    {
        $value = filter_var($stored, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);

        return is_int($value) ? $value : null;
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
