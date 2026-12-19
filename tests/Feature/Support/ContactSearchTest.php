<?php

use App\Models\Contact;
use App\Models\ContactPhone;
use App\Support\ContactSearch;

beforeEach(function () {
    $this->search = new ContactSearch;
});

it('returns nothing for queries shorter than two characters', function (string $query) {
    Contact::factory()->create(['name' => 'Mariana Exemplo']);

    expect($this->search->search($query))->toBe([]);
})->with(['', 'm', '  m  ']);

it('returns the real contacts that match, with phone, name and label', function () {
    Contact::factory()->create(['name' => 'Mariana Contato', 'phone' => '+5511988029000']);
    Contact::factory()->create(['name' => 'Mariano Contato', 'phone' => '+552133334444']);
    Contact::factory()->create(['name' => 'Joana Outra', 'phone' => '+5511966660000']);

    expect($this->search->search(' mari '))->toBe([
        ['phone' => '+5511988029000', 'name' => 'Mariana Contato', 'label' => 'Mariana Contato · +55 (11) 98802-9000'],
        ['phone' => '+552133334444', 'name' => 'Mariano Contato', 'label' => 'Mariano Contato · +55 (21) 3333-4444'],
    ]);
});

it('finds a contact by its primary phone', function () {
    Contact::factory()->create(['name' => 'Bianca Exemplo', 'phone' => '+5511988880000']);
    Contact::factory()->create(['name' => 'Outra Pessoa', 'phone' => '+5521912345678']);

    expect(array_column($this->search->search('98888-0000'), 'phone'))->toBe(['+5511988880000']);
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

it('returns at most twenty results', function () {
    foreach (range(1, 25) as $i) {
        Contact::factory()->create(['name' => sprintf('Contato Teste %02d', $i)]);
    }

    $results = $this->search->search('teste');

    expect($results)->toHaveCount(20)
        ->and($results[0]['name'])->toBe('Contato Teste 01')
        ->and($results[19]['name'])->toBe('Contato Teste 20');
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
