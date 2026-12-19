<?php

use App\Support\JetSales\LegacyMessageText;

it('parses the signature of a message sent by the company', function (string $raw, ?string $signature, string $body) {
    $text = LegacyMessageText::parse($raw, true, 'chat');

    expect($text->signature)->toBe($signature)
        ->and($text->body)->toBe($body)
        ->and($text->skip)->toBeNull();
})->with([
    'dash' => ["*Ingrid - Seu Transfer*:\nBom dia!", 'Ingrid', 'Bom dia!'],
    'da' => ["*Aliah da Seu Transfer*:\nOlá", 'Aliah', 'Olá'],
    'accent, no colon' => ["*Cláudio - Seu Transfer*\nOi", 'Cláudio', 'Oi'],
    'same line' => ['*Felipe - Seu Transfer*: Tudo certo', 'Felipe', 'Tudo certo'],
    'windows line break' => ["*Ingrid da Seu Transfer*:\r\nSegue o link", 'Ingrid', 'Segue o link'],
    'keeps the rest of the text' => ["*Ingrid - Seu Transfer*:\nR\$431 no PIX*\nOu\nR\$490 no cartão", 'Ingrid', "R\$431 no PIX*\nOu\nR\$490 no cartão"],
    'bold that is not a signature' => ["*Como funciona*\nNosso serviço", null, "*Como funciona*\nNosso serviço"],
    'bold title with the company name' => ["*ORÇAMENTO - Seu Transfer premium*\nR\$ 300", null, "*ORÇAMENTO - Seu Transfer premium*\nR\$ 300"],
    'signature not at the start' => ["Oi\n*Ingrid - Seu Transfer*:\nx", null, "Oi\n*Ingrid - Seu Transfer*:\nx"],
    'no signature' => ['Boa tarde', null, 'Boa tarde'],
]);

it('never treats a signature in a message from the lead', function () {
    $text = LegacyMessageText::parse("*Ingrid - Seu Transfer*:\nBom dia!", false, 'chat');

    expect($text->signature)->toBeNull()
        ->and($text->body)->toBe("*Ingrid - Seu Transfer*:\nBom dia!");
});

it('normalizes the signature name to look the user up', function () {
    expect(LegacyMessageText::signatureKey('Cláudio'))->toBe('claudio')
        ->and(LegacyMessageText::signatureKey('INGRID'))->toBe('ingrid')
        ->and(LegacyMessageText::signatureKey(' Vitória '))->toBe('vitoria');
});

it('turns media into a labelled line of text', function (string $mediaType, string $label) {
    expect(LegacyMessageText::parse('', false, $mediaType)->body)->toBe($label)
        ->and(LegacyMessageText::parse('', false, $mediaType)->skip)->toBeNull()
        ->and(LegacyMessageText::parse('Foto do carro', false, $mediaType)->body)->toBe("{$label}\nFoto do carro");
})->with([
    ['image', '[Imagem]'],
    ['ptt', '[Áudio]'],
    ['audio', '[Áudio]'],
    ['application', '[Documento]'],
    ['file', '[Documento]'],
    ['document', '[Documento]'],
    ['sticker', '[Figurinha]'],
    ['video', '[Vídeo]'],
    ['location', '[Localização]'],
    ['vcard', '[Contato]'],
    ['multi_vcard', '[Contato]'],
    ['call', '[Ligação]'],
    ['tipo_novo', '[Mídia]'],
]);

it('keeps plain text types as they came', function (string $mediaType) {
    expect(LegacyMessageText::parse('Bom dia', false, $mediaType)->body)->toBe('Bom dia');
})->with(['chat', 'text', 'quick_reply', 'template', 'ephemeral', 'edited', '']);

it('labels the media after removing the signature', function () {
    $text = LegacyMessageText::parse("*Ingrid - Seu Transfer*:\nSegue o comprovante", true, 'image');

    expect($text->signature)->toBe('Ingrid')
        ->and($text->body)->toBe("[Imagem]\nSegue o comprovante");
});

it('skips reactions, revoked messages and empty text', function (string $body, bool $fromMe, string $mediaType, string $skip) {
    expect(LegacyMessageText::parse($body, $fromMe, $mediaType)->skip)->toBe($skip);
})->with([
    ['👍', false, 'reaction', 'reaction'],
    ['', false, 'revoke', 'revoked'],
    ['', false, 'chat', 'empty'],
    ["  \n ", false, 'text', 'empty'],
    ['', true, '', 'empty'],
    ["*Ingrid - Seu Transfer*:\n", true, 'chat', 'empty'],
]);
