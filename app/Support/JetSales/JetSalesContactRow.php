<?php

namespace App\Support\JetSales;

use App\Support\PhoneNormalizer;
use Carbon\CarbonImmutable;

/**
 * One interpreted row of the JetSales contacts export.
 */
final readonly class JetSalesContactRow
{
    private const int NAME_MAX = 150;

    private const int EMAIL_MAX = 255;

    /**
     * @param  array<string, string|null>  $raw
     */
    private function __construct(
        public int $jetsalesId,
        public ?string $phone,
        public ?string $skipReason,
        public string $name,
        public ?string $email,
        public ?CarbonImmutable $createdAt,
        public bool $nameIsUseful,
        public bool $emailDiscarded,
        public array $raw,
    ) {}

    /**
     * @param  array<string, string|null>  $raw
     */
    public static function from(array $raw): self
    {
        $digits = PhoneNormalizer::digits($raw['number'] ?? null);
        $phone = $digits === '' ? null : PhoneNormalizer::key(str_starts_with($digits, '55') ? $digits : '+'.$digits);

        $isGroup = in_array(strtolower(trim((string) ($raw['isGroup'] ?? ''))), ['1', 'true'], true);
        $skipReason = $isGroup ? 'group' : ($phone === null ? 'invalid_phone' : null);

        [$name, $useful] = self::resolveName($raw, $digits, $phone);
        [$email, $discarded] = self::resolveEmail($raw['email'] ?? null);

        return new self(
            jetsalesId: (int) ($raw['id'] ?? 0),
            phone: $phone,
            skipReason: $skipReason,
            name: $name,
            email: $email,
            createdAt: self::resolveCreatedAt($raw['createdAt'] ?? null),
            nameIsUseful: $useful,
            emailDiscarded: $discarded,
            raw: $raw,
        );
    }

    /**
     * @param  array<string, string|null>  $raw
     * @return array{0: string, 1: bool}
     */
    private static function resolveName(array $raw, string $digits, ?string $phone): array
    {
        foreach ([$raw['name'] ?? null, $raw['pushname'] ?? null] as $candidate) {
            $candidate = trim((string) $candidate);

            if (self::isUseful($candidate, $digits)) {
                return [mb_substr($candidate, 0, self::NAME_MAX), true];
            }
        }

        $fallback = PhoneNormalizer::format($phone) ?? trim((string) ($raw['number'] ?? ''));

        return [mb_substr($fallback, 0, self::NAME_MAX), false];
    }

    private static function isUseful(string $name, string $numberDigits): bool
    {
        return $name !== ''
            && preg_match('/\p{L}/u', $name) === 1
            && PhoneNormalizer::digits($name) !== $numberDigits;
    }

    /**
     * @return array{0: ?string, 1: bool}
     */
    private static function resolveEmail(?string $value): array
    {
        $email = mb_strtolower(trim((string) $value));

        if ($email === '') {
            return [null, false];
        }

        if (mb_strlen($email) > self::EMAIL_MAX || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return [null, true];
        }

        return [$email, false];
    }

    private static function resolveCreatedAt(?string $value): ?CarbonImmutable
    {
        $value = trim((string) $value);

        if ($value === '' || ! is_numeric($value)) {
            return null;
        }

        $serial = (float) $value;

        if (! is_finite($serial) || $serial < 0) {
            return null;
        }

        $date = CarbonImmutable::create(1899, 12, 30, 0, 0, 0, 'UTC')->addSeconds((int) round($serial * 86400));

        if ($date->lt(CarbonImmutable::create(2015, 1, 1, 0, 0, 0, 'UTC')) || $date->gt(CarbonImmutable::now('UTC')->addDay())) {
            return null;
        }

        return $date;
    }
}
