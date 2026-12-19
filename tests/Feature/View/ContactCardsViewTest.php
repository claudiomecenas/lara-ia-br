<?php

use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Message;

function sharedContactsMessage(array $meta, string $body = 'Contato: Fulano de Tal'): Message
{
    $conversation = Conversation::factory()->create();

    return Message::factory()->for($conversation)->create([
        'type' => MessageType::Inbound,
        'kind' => MessageKind::Contacts,
        'body' => $body,
        'meta' => $meta,
    ]);
}

function renderSharedContacts(Message $message, bool $archived = false): string
{
    return view('livewire.chat.message', ['message' => $message->fresh(), 'archived' => $archived])->render();
}

it('draws one card per shared contact with phones, labels, e-mail and copy buttons', function () {
    $message = sharedContactsMessage(['contacts' => [
        ['name' => 'Fulano de Tal', 'organization' => 'Empresa Exemplo', 'phones' => [
            ['phone' => '+5511988880000', 'label' => 'Celular'],
            ['phone' => '+551133330000', 'label' => null],
        ], 'emails' => ['fulano@exemplo.com.br']],
        ['name' => 'Beltrana', 'organization' => null, 'phones' => [], 'emails' => []],
    ]]);

    $html = renderSharedContacts($message);

    expect(substr_count($html, 'data-contact-card'))->toBe(2)
        ->and($html)->toContain('Fulano de Tal')
        ->toContain('Empresa Exemplo')
        ->toContain('Beltrana')
        ->toContain('+55 (11) 98888-0000')
        ->toContain('Celular')
        ->toContain('fulano@exemplo.com.br')
        ->toContain('data-copy="+5511988880000"')
        ->toContain('aria-label="Copiar +5511988880000"')
        ->toContain('data-copy="fulano@exemplo.com.br"')
        ->toContain('navigator.clipboard')
        ->toContain('Copiado')
        ->not->toContain('<img');
});

it('escapes what the contact wrote', function () {
    $message = sharedContactsMessage(['contacts' => [
        ['name' => '<b>Negrito</b>', 'organization' => '<i>Org</i>', 'phones' => [['phone' => '+5511988880000', 'label' => null]], 'emails' => ['a"b@exemplo.com']],
    ]]);

    $html = renderSharedContacts($message);

    expect($html)->toContain('&lt;b&gt;Negrito&lt;/b&gt;')->not->toContain('<b>Negrito')
        ->toContain('&lt;i&gt;Org&lt;/i&gt;')
        ->not->toContain('data-copy="a"b');
});

it('shows the body when nothing could be read', function (array $meta) {
    $html = renderSharedContacts(sharedContactsMessage($meta, '[Contato]'));

    expect($html)->toContain('[Contato]')->not->toContain('data-contact-card');
})->with([
    'empty list' => [['contacts' => []]],
    'missing' => [[]],
    'not a list' => [['contacts' => 'texto']],
]);

it('skips malformed entries but keeps the valid ones', function () {
    $html = renderSharedContacts(sharedContactsMessage(['contacts' => ['lixo', ['name' => 'Valido', 'phones' => 'x', 'emails' => null]]]));

    expect(substr_count($html, 'data-contact-card'))->toBe(1)->and($html)->toContain('Valido');
});

it('shows only the body in the compact history', function () {
    $html = renderSharedContacts(sharedContactsMessage(['contacts' => [
        ['name' => 'Fulano de Tal', 'organization' => null, 'phones' => [['phone' => '+5511988880000', 'label' => null]], 'emails' => []],
    ]], 'Contato: Fulano de Tal, +55 (11) 98888-0000'), archived: true);

    expect($html)->toContain('Contato: Fulano de Tal, +55 (11) 98888-0000')
        ->not->toContain('data-contact-card')
        ->not->toContain('data-copy');
});
