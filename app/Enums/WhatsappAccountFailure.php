<?php

namespace App\Enums;

/**
 * Why a read of the WhatsApp account at Meta did not work. Each reason has its own text in Portuguese, the one
 * the screens show; none of them carries the token.
 */
enum WhatsappAccountFailure: string
{
    case InvalidToken = 'invalid_token';
    case AccountNotFound = 'account_not_found';
    case AccessDenied = 'access_denied';
    case Unreachable = 'unreachable';
    case Other = 'other';

    public function message(): string
    {
        return match ($this) {
            self::InvalidToken => 'A Meta recusou o token de acesso desta empresa. Confira o token em Configurações → WhatsApp.',
            self::AccountNotFound => 'A Meta não encontrou a conta do WhatsApp informada. Confira o identificador da conta em Configurações → WhatsApp.',
            self::AccessDenied => 'O token de acesso não tem permissão para ler esta conta do WhatsApp. Confira as permissões do token na Meta.',
            self::Unreachable => 'Não foi possível falar com a Meta agora. Tente de novo em alguns minutos.',
            self::Other => 'A Meta devolveu um erro inesperado.',
        };
    }
}
