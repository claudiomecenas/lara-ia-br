<?php

namespace App\Enums;

enum ContactEmailAlert: string
{
    case SuspectedTypo = 'suspected_typo';
    case OtherContact = 'other_contact';

    public function label(): string
    {
        return match ($this) {
            self::SuspectedTypo => 'Parece erro de digitação',
            self::OtherContact => 'Já está em outro contato',
        };
    }
}
