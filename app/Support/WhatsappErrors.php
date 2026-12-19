<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Why Meta refused a message, in the words the team reads. Unknown codes keep Meta's own text.
 */
final class WhatsappErrors
{
    public const int OUTSIDE_WINDOW = 131047;

    public const int MAX_LENGTH = 500;

    private const array KNOWN = [
        self::OUTSIDE_WINDOW => 'Fora da janela de 24 horas: envie uma mensagem de retomada',
        131026 => 'Este número não recebe mensagens pelo WhatsApp',
        132001 => 'Modelo inexistente ou não aprovado na Meta',
        131048 => 'Limite de envio da Meta atingido; tente de novo mais tarde',
        131056 => 'Limite de envio da Meta atingido; tente de novo mais tarde',
        130429 => 'Limite de envio da Meta atingido; tente de novo mais tarde',
        131042 => 'Problema de pagamento na conta do WhatsApp',
    ];

    public static function describe(?int $code, string $fallback): string
    {
        $text = self::KNOWN[$code ?? 0] ?? trim($fallback);

        return Str::limit($text === '' ? 'A Meta recusou a mensagem' : $text, self::MAX_LENGTH, '');
    }
}
