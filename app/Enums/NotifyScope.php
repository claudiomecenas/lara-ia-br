<?php

namespace App\Enums;

/**
 * Which conversations alert a user: every lead message, or only their own and the pending ones.
 */
enum NotifyScope: string
{
    case All = 'all';
    case Mine = 'mine';

    public function label(): string
    {
        return match ($this) {
            self::All => 'Todas as novas mensagens',
            self::Mine => 'Só os meus atendimentos',
        };
    }
}
