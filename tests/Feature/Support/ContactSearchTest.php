<?php

use App\Models\Contact;
use App\Models\ContactPhone;
use App\Services\LaraTransfer\UnconfiguredLaraTransferClient;
use App\Support\ContactSearch;
use Tests\Support\FakeLaraTransferClient;

beforeEach(function () {
    $this->fake = new FakeLaraTransferClient;
    $this->search = new ContactSearch($this->fake);
});

it('returns nothing for queries shorter than two characters without calling the laratransfer', function (string $query) {
    Contact::factory()->create(['name' => 'Mariana Exemplo']);
    $this->fake->withSearchResults([['name' => 'Mariana Exemplo', 'phone' => '+5511988029000']]);

    expect($this->search->search($query))->toBe([])
        ->and($this->fake->calls())->toBe(0);
})->with(['', 'm', '  m  ']);

it('merges clients first and contacts after, deduplicating phones with the client winning', function () {
    $this->fake->withSearchResults([
        ['name' => 'Mariana Cliente', 'phone' => '+5511988029000'],
        ['name' => 'Ana Cliente', 'phone' => '+5511977770000'],
    ]);
    Contact::factory()->create(['name' => 'Mariana Contato', 'phone' => '+5511988029000']);
    Contact::factory()->create(['name' => 'Mariano Contato', 'phone' => '+552133334444']);
    Contact::factory()->create(['name' => 'Joana Outra', 'phone' => '+5511966660000']);

    expect($this->search->search(' mari '))->toBe([
        ['phone' => '+5511988029000', 'name' => 'Mariana Cliente', 'source' => 'client', 'label' => 'Mariana Cliente · +55 (11) 98802-9000 · Cliente'],
        ['phone' => '+5511977770000', 'name' => 'Ana Cliente', 'source' => 'client', 'label' => 'Ana Cliente · +55 (11) 97777-0000 · Cliente'],
        ['phone' => '+552133334444', 'name' => 'Mariano Contato', 'source' => 'contact', 'label' => 'Mariano Contato · +55 (21) 3333-4444 · Contato'],
    ])->and($this->search->unavailable())->toBeFalse();
});

it('finds contacts by name case insensitively and by the digits of the phone', function () {
    Contact::factory()->create(['name' => 'Beatriz Exemplo', 'phone' => '+5511955551234']);
    Contact::factory()->create(['name' => 'Carla Fictícia', 'phone' => '+5511944449999']);

    expect(array_column($this->search->search('BEATRIZ'), 'name'))->toBe(['Beatriz Exemplo'])
        ->and(array_column($this->search->search('(11) 95555-12'), 'name'))->toBe(['Beatriz Exemplo']);
});

it('orders contacts by name', function () {
    Contact::factory()->create(['name' => 'Zélia Teste']);
    Contact::factory()->create(['name' => 'Alice Teste']);

    expect(array_column($this->search->search('teste'), 'name'))->toBe(['Alice Teste', 'Zélia Teste']);
});

it('ignores the synthetic contacts of the simulator', function () {
    Contact::factory()->simulation()->create(['name' => 'Lead Simulado']);
    Contact::factory()->create(['name' => 'Lead Real']);

    expect(array_column($this->search->search('lead'), 'name'))->toBe(['Lead Real']);
});

it('returns at most twenty results, clients first', function () {
    $clients = [];
    foreach (range(1, 15) as $i) {
        $clients[] = ['name' => sprintf('Cliente Teste %02d', $i), 'phone' => sprintf('+55119880%05d', $i)];
    }
    $this->fake->withSearchResults($clients);
    foreach (range(1, 10) as $i) {
        Contact::factory()->create(['name' => sprintf('Contato Teste %02d', $i)]);
    }

    $results = $this->search->search('teste');

    expect($results)->toHaveCount(20)
        ->and(array_count_values(array_column($results, 'source')))->toBe(['client' => 15, 'contact' => 5])
        ->and($results[15]['name'])->toBe('Contato Teste 01');
});

it('falls back to contacts and flags unavailable when the laratransfer fails', function () {
    $this->fake->failing();
    Contact::factory()->create(['name' => 'Mariana Contato', 'phone' => '+5511988029000']);

    expect($this->search->search('mari'))->toBe([
        ['phone' => '+5511988029000', 'name' => 'Mariana Contato', 'source' => 'contact', 'label' => 'Mariana Contato · +55 (11) 98802-9000 · Contato'],
    ])->and($this->search->unavailable())->toBeTrue();
});

it('resets the unavailable flag on each search', function () {
    $this->fake->failing();
    $this->search->search('mari');
    expect($this->search->unavailable())->toBeTrue();

    $this->search->search('m');
    expect($this->search->unavailable())->toBeFalse();
});

it('does not flag unavailable when the laratransfer is not configured', function () {
    Contact::factory()->create(['name' => 'Mariana Contato']);
    $search = new ContactSearch(new UnconfiguredLaraTransferClient);

    expect(array_column($search->search('mari'), 'source'))->toBe(['contact'])
        ->and($search->unavailable())->toBeFalse();
});

it('finds an accented name from the unaccented query', function () {
    Contact::factory()->create(['name' => 'Zélia Exemplo', 'phone' => '+5511988031001']);

    expect(array_column($this->search->search('zelia'), 'name'))->toBe(['Zélia Exemplo']);
});

it('finds an unaccented name from the accented query', function () {
    Contact::factory()->create(['name' => 'Zelia Exemplo', 'phone' => '+5511988031002']);

    expect(array_column($this->search->search('Zélia'), 'name'))->toBe(['Zelia Exemplo']);
});

it('ignores case and accents together', function () {
    Contact::factory()->create(['name' => 'Marcia Teste', 'phone' => '+5511988031003']);

    expect(array_column($this->search->search('MÁRCIA'), 'name'))->toBe(['Marcia Teste']);
});

it('finds a contact by one of its other numbers, answering with the primary phone', function () {
    $contact = Contact::factory()->create(['name' => 'Bianca Exemplo', 'phone' => '+5511988880000']);
    ContactPhone::factory()->for($contact)->create(['phone' => '+5567991110000']);
    Contact::factory()->create(['name' => 'Outra Pessoa', 'phone' => '+5521912345678']);

    expect(array_column($this->search->search('99111-0000'), 'phone'))->toBe(['+5511988880000']);
});
