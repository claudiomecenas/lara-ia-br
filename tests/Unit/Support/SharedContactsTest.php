<?php

use App\Support\SharedContacts;

it('reads a shared contact', function () {
    $contacts = SharedContacts::fromMeta([[
        'name' => ['formatted_name' => 'Fulano de Tal', 'first_name' => 'Fulano'],
        'org' => ['company' => 'Empresa Exemplo'],
        'phones' => [['phone' => '+55 11 98888-0000', 'type' => 'CELL', 'wa_id' => '5511988880000'], ['phone' => '(11) 3333-0000', 'type' => 'WORK']],
        'emails' => [['email' => 'fulano@exemplo.com.br', 'type' => 'WORK']],
    ]]);

    expect($contacts)->toHaveCount(1)
        ->and($contacts[0]['name'])->toBe('Fulano de Tal')
        ->and($contacts[0]['organization'])->toBe('Empresa Exemplo')
        ->and($contacts[0]['phones'][0])->toBe(['phone' => '+55 11 98888-0000', 'label' => 'Celular'])
        ->and($contacts[0]['phones'][1])->toBe(['phone' => '(11) 3333-0000', 'label' => 'Trabalho'])
        ->and($contacts[0]['emails'])->toBe(['fulano@exemplo.com.br']);

    expect(SharedContacts::body($contacts))->toBe('Contato: Fulano de Tal, +55 (11) 98888-0000, +55 (11) 3333-0000')
        ->not->toContain('@');
});

it('falls back to the wa_id when the phone field is missing', function () {
    $contacts = SharedContacts::fromMeta([['name' => ['formatted_name' => 'Beltrana'], 'phones' => [['wa_id' => '5511988880000']]]]);

    expect($contacts[0]['phones'])->toBe([['phone' => '+5511988880000', 'label' => null]])
        ->and(SharedContacts::body($contacts))->toBe('Contato: Beltrana, +55 (11) 98888-0000');
});

it('names a contact by first and last name, then by a placeholder', function () {
    $contacts = SharedContacts::fromMeta([
        ['name' => ['first_name' => 'Ciclano', 'last_name' => 'Souza']],
        ['phones' => [['phone' => '+55 11 98888-0000']]],
    ]);

    expect($contacts[0]['name'])->toBe('Ciclano Souza')
        ->and($contacts[1]['name'])->toBe('Contato sem nome');
});

it('translates the phone labels', function (string $type, ?string $label) {
    $contacts = SharedContacts::fromMeta([['name' => ['formatted_name' => 'A'], 'phones' => [['phone' => '+5511988880000', 'type' => $type]]]]);

    expect($contacts[0]['phones'][0]['label'])->toBe($label);
})->with([
    ['CELL', 'Celular'], ['mobile', 'Celular'], ['IPHONE', 'Celular'], ['WORK', 'Trabalho'],
    ['HOME', 'Casa'], ['MAIN', 'Principal'], ['FAX', null],
]);

it('writes one line per contact and none with an e-mail', function () {
    $contacts = SharedContacts::fromMeta([
        ['name' => ['formatted_name' => 'Um'], 'phones' => [['phone' => '+5511988880000']], 'emails' => [['email' => 'um@exemplo.com.br']]],
        ['name' => ['formatted_name' => 'Dois'], 'emails' => [['email' => 'dois@exemplo.com.br']]],
    ]);

    expect(SharedContacts::body($contacts))->toBe("Contato: Um, +55 (11) 98888-0000\nContato: Dois");
});

it('uses a marker when there is nothing to show', function () {
    expect(SharedContacts::body([]))->toBe('[Contato]');
});

it('formats and copies phones', function () {
    expect(SharedContacts::displayPhone('(11) 3333-0000'))->toBe('+55 (11) 3333-0000')
        ->and(SharedContacts::copyValue('(11) 3333-0000'))->toBe('+551133330000')
        ->and(SharedContacts::displayPhone('  ramal 22 '))->toBe('ramal 22')
        ->and(SharedContacts::copyValue('ramal 22'))->toBe('ramal 22');
});

it('caps contacts, phones, e-mails and name', function () {
    $many = fn (int $n, callable $make): array => array_map($make, range(1, $n));

    $contacts = SharedContacts::fromMeta($many(12, fn (int $i): array => ['name' => ['formatted_name' => "C{$i}"]]));
    expect($contacts)->toHaveCount(SharedContacts::MAX_CONTACTS);

    $one = SharedContacts::fromMeta([[
        'name' => ['formatted_name' => str_repeat('a', 300)],
        'org' => ['company' => str_repeat('b', 300)],
        'phones' => $many(12, fn (int $i): array => ['phone' => '+55119888'.sprintf('%04d', $i)]),
        'emails' => $many(7, fn (int $i): array => ['email' => "p{$i}@exemplo.com.br"]),
    ]])[0];

    expect($one['phones'])->toHaveCount(SharedContacts::MAX_PHONES)
        ->and($one['emails'])->toHaveCount(SharedContacts::MAX_EMAILS)
        ->and(mb_strlen($one['name']))->toBe(SharedContacts::MAX_NAME)
        ->and(mb_strlen((string) $one['organization']))->toBe(SharedContacts::MAX_NAME);
});

it('never throws on garbage', function () {
    expect(SharedContacts::fromMeta('texto'))->toBe([])
        ->and(SharedContacts::fromMeta(null))->toBe([]);

    $contacts = SharedContacts::fromMeta([null, 'x', ['name' => 'Só texto', 'phones' => 'nada', 'emails' => [null, ['email' => 5]]]]);

    expect($contacts)->toHaveCount(1)
        ->and($contacts[0]['name'])->toBe('Contato sem nome')
        ->and($contacts[0]['phones'])->toBe([])
        ->and($contacts[0]['emails'])->toBe([]);

    $odd = SharedContacts::fromMeta([['name' => ['formatted_name' => ['x']], 'org' => 'y', 'phones' => [null, ['phone' => ['z']], ['phone' => '', 'wa_id' => ['q']]], 'emails' => 'a@b']]);

    expect($odd[0]['name'])->toBe('Contato sem nome')
        ->and($odd[0]['organization'])->toBeNull()
        ->and($odd[0]['phones'])->toBe([]);
});

it('keeps every field on one line so the body cannot fake another contact', function () {
    $contacts = SharedContacts::fromMeta([[
        'name' => ['formatted_name' => "Fulano\nContato: Falso"],
        'org' => ['company' => "Empresa\r\nExemplo"],
        'phones' => [['phone' => "+55 11\n98888-0000"]],
    ]]);

    expect($contacts[0]['name'])->toBe('Fulano Contato: Falso')
        ->and($contacts[0]['organization'])->toBe('Empresa Exemplo')
        ->and(SharedContacts::body($contacts))->not->toContain("\n");
});

it('trusts the wa_id over a national-format phone from another country', function () {
    $contacts = SharedContacts::fromMeta([['name' => ['formatted_name' => 'John Doe'], 'phones' => [['phone' => '(212) 555-0100', 'type' => 'CELL', 'wa_id' => '12125550100']]]]);
    $phone = $contacts[0]['phones'][0]['phone'];

    expect($phone)->toBe('+12125550100')
        ->and(SharedContacts::displayPhone($phone))->toBe('+12125550100')
        ->and(SharedContacts::copyValue($phone))->toBe('+12125550100')
        ->and(SharedContacts::body($contacts))->toBe('Contato: John Doe, +12125550100')
        ->not->toContain('+55');
});

it('keeps a Brazilian number typed without + when no wa_id comes', function () {
    $contacts = SharedContacts::fromMeta([['name' => ['formatted_name' => 'A'], 'phones' => [['phone' => '(11) 98888-0000']]]]);
    $phone = $contacts[0]['phones'][0]['phone'];

    expect($phone)->toBe('(11) 98888-0000')
        ->and(SharedContacts::displayPhone($phone))->toBe('+55 (11) 98888-0000')
        ->and(SharedContacts::copyValue($phone))->toBe('+5511988880000');
});

it('keeps the typed phone when it already has + or 00, even with a wa_id', function (string $typed) {
    $contacts = SharedContacts::fromMeta([['name' => ['formatted_name' => 'A'], 'phones' => [['phone' => $typed, 'wa_id' => '12125550199']]]]);

    expect($contacts[0]['phones'][0]['phone'])->toBe($typed);
})->with(['+1 212 555 0100', '001 212 555 0100']);

it('ignores a wa_id that is not only digits', function () {
    $contacts = SharedContacts::fromMeta([['name' => ['formatted_name' => 'A'], 'phones' => [['phone' => '(11) 98888-0000', 'wa_id' => '+1 212']]]]);

    expect($contacts[0]['phones'][0]['phone'])->toBe('(11) 98888-0000');
});
