<?php

namespace App\Support;

/**
 * The rule of a company's subdomain: only a-z, 0-9 and hyphen, 3 to 40 characters, no hyphen at either
 * end, and never one of the reserved names. Whether it is already taken is decided where companies are created.
 */
class Subdomain
{
    public const int MIN_LENGTH = 3;

    public const int MAX_LENGTH = 40;

    /**
     * The reason the subdomain is refused, in Portuguese, or null when it is acceptable.
     */
    public static function validate(string $subdomain): ?string
    {
        if (preg_match('/\A[a-z0-9-]*\z/', $subdomain) !== 1) {
            return 'O subdomínio só pode ter letras minúsculas de a a z, números e hífen.';
        }

        $length = strlen($subdomain);

        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            return 'O subdomínio precisa ter de '.self::MIN_LENGTH.' a '.self::MAX_LENGTH.' caracteres.';
        }

        if (str_starts_with($subdomain, '-') || str_ends_with($subdomain, '-')) {
            return 'O subdomínio não pode começar nem terminar com hífen.';
        }

        if (in_array($subdomain, self::reserved(), true)) {
            return 'O subdomínio "'.$subdomain.'" é reservado e não pode ser usado por uma empresa.';
        }

        return null;
    }

    public static function isValid(string $subdomain): bool
    {
        return self::validate($subdomain) === null;
    }

    /**
     * @return list<string>
     */
    public static function reserved(): array
    {
        $reserved = config('tenancy.reserved_subdomains', []);

        return is_array($reserved) ? array_values(array_map(strval(...), $reserved)) : [];
    }
}
