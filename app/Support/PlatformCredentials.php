<?php

namespace App\Support;

use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * How a person of the platform gets in, handed back once. The password exists in plain text only here; the
 * database keeps a hash. Never log, cache nor store this object.
 */
final readonly class PlatformCredentials
{
    private const int PASSWORD_LENGTH = 24;

    public function __construct(
        public string $email,
        #[SensitiveParameter] public string $password,
    ) {}

    /**
     * New credentials for the e-mail, with a generated password.
     */
    public static function generateFor(string $email): self
    {
        return new self($email, Str::password(self::PASSWORD_LENGTH, symbols: false));
    }
}
