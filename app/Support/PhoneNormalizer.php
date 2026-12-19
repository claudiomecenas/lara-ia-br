<?php

namespace App\Support;

/**
 * Canonical phone of a contact: E.164 with a leading `+`. Brazilian numbers get the ninth
 * digit rule (mobile with 8 digits starting with 6-9 gains the 9; landlines starting with
 * 2-5 keep 8). Numbers from other countries are accepted only with a `+` or `00` prefix.
 */
final class PhoneNormalizer
{
    private const string COUNTRY = '55';

    public static function digits(?string $raw): string
    {
        return preg_replace('/\D+/', '', (string) $raw) ?? '';
    }

    public static function key(?string $raw): ?string
    {
        $trimmed = trim((string) $raw);
        $digits = self::digits($trimmed);
        $hasCountryPrefix = str_starts_with($trimmed, '+') || str_starts_with($digits, '00');

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if ($hasCountryPrefix && ! str_starts_with($digits, self::COUNTRY)) {
            $length = strlen($digits);

            return $length >= 8 && $length <= 15 ? '+'.$digits : null;
        }

        $brazilian = self::normalizeBrazilian($digits);

        return $brazilian === null ? null : '+'.$brazilian;
    }

    public static function format(?string $canonical): ?string
    {
        if ($canonical === null) {
            return null;
        }

        if (! preg_match('/^\+55(\d{2})(\d{8,9})$/', $canonical, $m)) {
            return $canonical;
        }

        $local = $m[2];
        $split = strlen($local) === 9 ? 5 : 4;

        return sprintf('+55 (%s) %s-%s', $m[1], substr($local, 0, $split), substr($local, $split));
    }

    private static function normalizeBrazilian(string $digits): ?string
    {
        $length = strlen($digits);

        if ($length === 10 || $length === 11) {
            $digits = self::COUNTRY.$digits;
        } elseif ($length === 12 || $length === 13) {
            if (! str_starts_with($digits, self::COUNTRY)) {
                return null;
            }
        } else {
            return null;
        }

        $local = self::applyNinthDigit(substr($digits, 4));

        return $local === null ? null : self::COUNTRY.substr($digits, 2, 2).$local;
    }

    private static function applyNinthDigit(string $local): ?string
    {
        if (strlen($local) === 9) {
            return $local;
        }

        if (strlen($local) !== 8) {
            return null;
        }

        $first = $local[0];

        if ($first >= '6' && $first <= '9') {
            return '9'.$local;
        }

        if ($first >= '2' && $first <= '5') {
            return $local;
        }

        return null;
    }
}
