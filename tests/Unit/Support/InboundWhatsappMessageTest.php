<?php

use App\Enums\MessageKind;
use App\Models\Message;
use App\Support\InboundWhatsappMessage;

/**
 * @param  array<string, mixed>  $extra
 */
function metaMessage(string $type, array $extra = [], string $from = '5511999990000'): array
{
    return ['from' => $from, 'id' => "wamid.{$type}", 'timestamp' => '1760000000', 'type' => $type, ...$extra];
}

$contacts = [['wa_id' => '5511999990000', 'profile' => ['name' => 'Mariana']]];

it('maps a text message', function () use ($contacts) {
    $inbound = InboundWhatsappMessage::fromMeta(metaMessage('text', ['text' => ['body' => 'Oi, Bela!']]), $contacts);

    expect($inbound->wamid)->toBe('wamid.text')
        ->and($inbound->waId)->toBe('5511999990000')
        ->and($inbound->profileName)->toBe('Mariana')
        ->and($inbound->kind)->toBe(MessageKind::Text)
        ->and($inbound->body)->toBe('Oi, Bela!')
        ->and($inbound->mediaId)->toBeNull()
        ->and($inbound->meta)->toBe([])
        ->and($inbound->isReaction())->toBeFalse()
        ->and($inbound->downloadsMedia())->toBeFalse();
});

it('maps an audio message as transcribing, normalizing the mime', function () use ($contacts) {
    $inbound = InboundWhatsappMessage::fromMeta(
        metaMessage('audio', ['audio' => ['id' => 'media-1', 'mime_type' => 'audio/ogg; codecs=opus', 'voice' => true]]),
        $contacts,
    );

    expect($inbound->kind)->toBe(MessageKind::Audio)
        ->and($inbound->body)->toBe(InboundWhatsappMessage::TRANSCRIBING)
        ->and($inbound->mediaId)->toBe('media-1')
        ->and($inbound->mime)->toBe('audio/ogg')
        ->and($inbound->meta)->toBe(['media_id' => 'media-1', 'mime' => 'audio/ogg', 'transcription' => Message::TRANSCRIPTION_PENDING])
        ->and($inbound->downloadsMedia())->toBeTrue();
});

it('maps an image with and without caption', function () use ($contacts) {
    $withCaption = InboundWhatsappMessage::fromMeta(metaMessage('image', ['image' => ['id' => 'img-1', 'mime_type' => 'image/jpeg', 'caption' => 'Minhas malas']]), $contacts);
    $plain = InboundWhatsappMessage::fromMeta(metaMessage('image', ['image' => ['id' => 'img-2', 'mime_type' => 'image/jpeg']]), $contacts);

    expect($withCaption->kind)->toBe(MessageKind::Image)
        ->and($withCaption->body)->toBe('Minhas malas')
        ->and($withCaption->meta)->toBe(['media_id' => 'img-1', 'mime' => 'image/jpeg', 'caption' => 'Minhas malas'])
        ->and($plain->body)->toBe('[Imagem]')
        ->and($plain->meta['caption'])->toBeNull();
});

it('maps a document preferring caption, then filename, then a marker', function () use ($contacts) {
    $make = fn (array $document) => InboundWhatsappMessage::fromMeta(metaMessage('document', ['document' => ['id' => 'doc-1', 'mime_type' => 'application/pdf', ...$document]]), $contacts);

    expect($make(['caption' => 'Contrato assinado', 'filename' => 'contrato.pdf'])->body)->toBe('Contrato assinado')
        ->and($make(['filename' => 'contrato.pdf'])->body)->toBe('contrato.pdf')
        ->and($make([])->body)->toBe('[Documento]')
        ->and($make(['filename' => 'contrato.pdf'])->meta)->toBe(['media_id' => 'doc-1', 'mime' => 'application/pdf', 'filename' => 'contrato.pdf'])
        ->and($make([])->downloadsMedia())->toBeTrue();
});

it('maps a sticker without downloading it', function () use ($contacts) {
    $inbound = InboundWhatsappMessage::fromMeta(metaMessage('sticker', ['sticker' => ['id' => 'stk-1', 'mime_type' => 'image/webp']]), $contacts);

    expect($inbound->kind)->toBe(MessageKind::Sticker)
        ->and($inbound->body)->toBe('[Figurinha]')
        ->and($inbound->meta)->toBe(['media_id' => 'stk-1'])
        ->and($inbound->downloadsMedia())->toBeFalse();
});

it('maps a location, skipping empty fields', function () use ($contacts) {
    $full = InboundWhatsappMessage::fromMeta(metaMessage('location', ['location' => ['latitude' => -23.5505, 'longitude' => -46.6333, 'name' => 'Hotel Central', 'address' => 'Av. Paulista, 1000']]), $contacts);
    $bare = InboundWhatsappMessage::fromMeta(metaMessage('location', ['location' => ['latitude' => -23.5505, 'longitude' => -46.6333]]), $contacts);

    expect($full->kind)->toBe(MessageKind::Location)
        ->and($full->body)->toBe('Localização: Hotel Central, Av. Paulista, 1000 (-23.5505, -46.6333)')
        ->and($full->meta)->toBe(['latitude' => -23.5505, 'longitude' => -46.6333])
        ->and($bare->body)->toBe('Localização: (-23.5505, -46.6333)');
});

it('marks reactions to be ignored', function () use ($contacts) {
    $inbound = InboundWhatsappMessage::fromMeta(metaMessage('reaction', ['reaction' => ['message_id' => 'wamid.x', 'emoji' => '👍']]), $contacts);

    expect($inbound->kind)->toBeNull()
        ->and($inbound->isReaction())->toBeTrue()
        ->and($inbound->downloadsMedia())->toBeFalse();
});

it('maps unknown types as unsupported', function () use ($contacts) {
    $interactive = InboundWhatsappMessage::fromMeta(metaMessage('interactive', ['interactive' => ['type' => 'button_reply']]), $contacts);
    $untyped = InboundWhatsappMessage::fromMeta(['from' => '5511999990000', 'id' => 'wamid.z'], $contacts);

    expect($interactive->kind)->toBe(MessageKind::Unsupported)
        ->and($interactive->body)->toBe('[Mensagem não suportada: interactive]')
        ->and($interactive->meta)->toBe(['type' => 'interactive'])
        ->and($untyped->body)->toBe('[Mensagem não suportada: unknown]');
});

it('takes the profile name only from the contact with the same wa_id', function () {
    $contacts = [
        ['wa_id' => '5511888880000', 'profile' => ['name' => 'Outra Pessoa']],
        ['wa_id' => '5511999990000', 'profile' => ['name' => '  Mariana  ']],
    ];

    expect(InboundWhatsappMessage::fromMeta(metaMessage('text', ['text' => ['body' => 'x']]), $contacts)->profileName)->toBe('Mariana')
        ->and(InboundWhatsappMessage::fromMeta(metaMessage('text', ['text' => ['body' => 'x']]), [])->profileName)->toBeNull()
        ->and(InboundWhatsappMessage::fromMeta(metaMessage('text', ['text' => ['body' => 'x']]), [['wa_id' => '5511999990000', 'profile' => ['name' => '   ']]])->profileName)->toBeNull();
});

it('survives a hostile payload with arrays where strings are expected', function () {
    $text = InboundWhatsappMessage::fromMeta(
        ['from' => ['5511999990000'], 'id' => ['wamid.x'], 'type' => 'text', 'text' => ['body' => ['Oi']]],
        [['profile' => ['name' => 'Sem wa_id']], ['wa_id' => ['x'], 'profile' => 'nome']],
    );

    expect($text->kind)->toBe(MessageKind::Text)
        ->and($text->body)->toBe('')
        ->and($text->waId)->toBe('')
        ->and($text->wamid)->toBe('')
        ->and($text->profileName)->toBeNull();

    $notArray = InboundWhatsappMessage::fromMeta(metaMessage('text', ['text' => 'Oi solto']), []);
    expect($notArray->kind)->toBe(MessageKind::Text)->and($notArray->body)->toBe('');

    $image = InboundWhatsappMessage::fromMeta(metaMessage('image', ['image' => ['id' => ['img'], 'caption' => ['legenda'], 'mime_type' => ['image/jpeg']]]), []);
    expect($image->kind)->toBe(MessageKind::Image)
        ->and($image->body)->toBe('[Imagem]')
        ->and($image->mediaId)->toBeNull()
        ->and($image->meta)->toBe(['media_id' => null, 'mime' => null, 'caption' => null]);
});

it('reads the quoted wamid from the context', function () use ($contacts) {
    $inbound = InboundWhatsappMessage::fromMeta(
        metaMessage('text', ['text' => ['body' => 'Sim'], 'context' => ['from' => '5511888880000', 'id' => 'wamid.QUOTED']]),
        $contacts,
    );

    expect($inbound->replyToWamid)->toBe('wamid.QUOTED');
});

it('has no quoted wamid without a usable context', function (array $extra) use ($contacts) {
    $inbound = InboundWhatsappMessage::fromMeta(metaMessage('text', ['text' => ['body' => 'Sim'], ...$extra]), $contacts);

    expect($inbound->replyToWamid)->toBeNull();
})->with([
    'forwarded only' => [['context' => ['forwarded' => true]]],
    'no context' => [[]],
    'context not an array' => [['context' => 'wamid.QUOTED']],
]);

it('maps shared contacts with a body that never carries the e-mails', function () use ($contacts) {
    $inbound = InboundWhatsappMessage::fromMeta(metaMessage('contacts', ['contacts' => [[
        'name' => ['formatted_name' => 'Fulano de Tal'],
        'phones' => [['phone' => '+55 11 98888-0000', 'type' => 'CELL']],
        'emails' => [['email' => 'fulano@exemplo.com.br']],
    ]]]), $contacts);

    expect($inbound->kind)->toBe(MessageKind::Contacts)
        ->and($inbound->body)->toBe('Contato: Fulano de Tal, +55 (11) 98888-0000')
        ->and($inbound->meta['contacts'][0]['emails'])->toBe(['fulano@exemplo.com.br'])
        ->and($inbound->meta['contacts'][0]['phones'][0]['label'])->toBe('Celular')
        ->and($inbound->downloadsMedia())->toBeFalse();
});

it('maps an empty or unreadable contacts list to the marker', function (mixed $list) use ($contacts) {
    $inbound = InboundWhatsappMessage::fromMeta(metaMessage('contacts', ['contacts' => $list]), $contacts);

    expect($inbound->kind)->toBe(MessageKind::Contacts)
        ->and($inbound->body)->toBe('[Contato]')
        ->and($inbound->meta)->toBe(['contacts' => []]);
})->with([[[]], ['texto'], [[null, 'x']]]);
