<?php

use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Models\Message;
use App\Support\MessageQuote;

function quoteMessage(MessageKind $kind, string $body, array $meta = [], MessageType $type = MessageType::Inbound, ?string $senderName = null): Message
{
    return (new Message)->forceFill([
        'type' => $type,
        'kind' => $kind,
        'body' => $body,
        'meta' => $meta,
        'sender_name' => $senderName,
    ]);
}

function quoteText(string $body): Message
{
    return quoteMessage(MessageKind::Text, $body);
}

it('cuts a long text to one line of 140 characters', function () {
    $quote = MessageQuote::excerpt(quoteText("Primeira linha\n\nsegunda  linha ".str_repeat('a', 200)));

    expect($quote)->toStartWith('Primeira linha segunda linha a')
        ->and(mb_strlen($quote))->toBe(141)
        ->and($quote)->toEndWith('…');
});

it('keeps a short text as it is', fn () => expect(MessageQuote::excerpt(quoteText('Chego às dez')))->toBe('Chego às dez'));

it('labels each kind', function (MessageKind $kind, array $meta, string $body, string $expected) {
    expect(MessageQuote::excerpt(quoteMessage($kind, $body, $meta)))->toBe($expected);
})->with([
    'image with caption' => [MessageKind::Image, ['caption' => 'Ponto de encontro'], 'Ponto de encontro', 'Imagem: Ponto de encontro'],
    'image alone' => [MessageKind::Image, ['caption' => null], '[Imagem]', 'Imagem'],
    'audio transcribed' => [MessageKind::Audio, ['transcription' => Message::TRANSCRIPTION_DONE], 'Chego às dez', 'Áudio: Chego às dez'],
    'audio pending' => [MessageKind::Audio, ['transcription' => Message::TRANSCRIPTION_PENDING], 'Transcrevendo…', 'Áudio'],
    'document' => [MessageKind::Document, ['filename' => 'voucher.pdf'], 'voucher.pdf', 'Documento: voucher.pdf'],
    'sticker' => [MessageKind::Sticker, [], '[Figurinha]', '[Figurinha]'],
]);

it('keeps html as plain text', fn () => expect(MessageQuote::excerpt(quoteText('<b>"oi"</b>')))->toBe('<b>"oi"</b>'));

it('names the author by type', function () {
    expect(MessageQuote::author(quoteMessage(MessageKind::Text, 'oi'), 'Maria'))->toBe('Maria')
        ->and(MessageQuote::author(quoteMessage(MessageKind::Text, 'oi', [], MessageType::Outbound, 'Aliah Souza'), 'Maria'))->toBe('Aliah Souza')
        ->and(MessageQuote::author(quoteMessage(MessageKind::Text, 'oi', [], MessageType::Ai, 'Zeta'), 'Maria'))->toBe('Zeta')
        ->and(MessageQuote::author(quoteMessage(MessageKind::Text, 'oi', [], MessageType::Outbound), 'Maria'))->toBe('Equipe');
});

it('gives the role by type', function () {
    expect(MessageQuote::role(quoteMessage(MessageKind::Text, 'oi')))->toBe('lead')
        ->and(MessageQuote::role(quoteMessage(MessageKind::Text, 'oi', [], MessageType::Outbound)))->toBe('team')
        ->and(MessageQuote::role(quoteMessage(MessageKind::Text, 'oi', [], MessageType::Ai)))->toBe('ai');
});

it('quotes a shared contact by the first line of its body', function () {
    $quote = MessageQuote::excerpt(quoteMessage(MessageKind::Contacts, "Contato: Fulano de Tal, +55 (11) 98888-0000\nContato: Beltrana"));

    expect($quote)->toBe('Contato: Fulano de Tal, +55 (11) 98888-0000');
});
