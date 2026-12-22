<?php

namespace App\Actions\Platform;

use RuntimeException;

/**
 * An operation of the platform does not apply; nothing was changed. The message (in Portuguese) names the
 * refused field, is shown to whoever asked, and never carries a password.
 */
class PlatformActionNotAllowed extends RuntimeException
{
    public const string FIELD_NAME = 'nome';

    public const string FIELD_EMAIL = 'e-mail';

    public const string FIELD_SUBDOMAIN = 'subdomínio';

    public const string FIELD_AI_CAP = 'teto mensal';

    /**
     * @param  string|null  $field  the refused field, in Portuguese; null when no field was refused
     */
    final public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }

    public static function refused(string $field, string $reason): self
    {
        return new self("O campo \"{$field}\" foi recusado: {$reason}", $field);
    }

    /**
     * There is no person of the platform with this e-mail.
     */
    public static function unknownPerson(string $email): self
    {
        return self::refused(self::FIELD_EMAIL, "\"{$email}\" não é de nenhuma pessoa da plataforma.");
    }
}
