<?php

use App\Support\WhatsappErrors;

it('explains the common Meta refusals in Portuguese', function (int $code, string $text) {
    expect(WhatsappErrors::describe($code, 'original message'))->toBe($text);
})->with([
    [131047, 'Fora da janela de 24 horas: envie uma mensagem de retomada'],
    [131026, 'Este número não recebe mensagens pelo WhatsApp'],
    [132001, 'Modelo inexistente ou não aprovado na Meta'],
    [131048, 'Limite de envio da Meta atingido; tente de novo mais tarde'],
    [131056, 'Limite de envio da Meta atingido; tente de novo mais tarde'],
    [130429, 'Limite de envio da Meta atingido; tente de novo mais tarde'],
    [131042, 'Problema de pagamento na conta do WhatsApp'],
]);

it('keeps the original text of an unknown refusal, within the column size', function () {
    expect(WhatsappErrors::describe(999, 'Something else'))->toBe('Something else')
        ->and(WhatsappErrors::describe(null, ''))->toBe('A Meta recusou a mensagem')
        ->and(mb_strlen(WhatsappErrors::describe(999, str_repeat('á', 900))))->toBe(500);
});
