<?php

use App\Enums\MarketingConsent;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Support\LocalTime;

it('answers 403 to who may not export and sends guests to login', function () {
    $this->get(route('marketing.export-emails'))->assertRedirect();

    loginAsAttendant();
    $this->get(route('marketing.export-emails'))->assertForbidden();
});

it('downloads the CSV with BOM, semicolons and the Brevo header', function () {
    loginAsManager();
    config(['app.name' => 'Lara.IA']);
    $ana = Contact::factory()->create(['name' => 'Ana', 'phone' => '+5511987654321', 'uf' => 'SP', 'city' => 'Santos']);
    ContactEmail::factory()->create(['contact_id' => $ana->id, 'email' => 'ana@exemplo.com']);
    $refused = Contact::factory()->create(['marketing_consent' => MarketingConsent::Refused]);
    ContactEmail::factory()->create(['contact_id' => $refused->id, 'email' => 'nao@exemplo.com']);

    $response = $this->get(route('marketing.export-emails'));
    $response->assertOk();
    $body = $response->streamedContent();

    expect($response->headers->get('content-disposition'))->toContain('emails-laraia-'.LocalTime::now()->format('Y-m-d').'.csv')
        ->and($response->headers->get('content-type'))->toContain('text/csv')
        ->and(str_starts_with($body, "\xEF\xBB\xBF"))->toBeTrue()
        ->and(explode("\n", trim(substr($body, 3))))->toBe([
            'EMAIL;NOME;SOBRENOME;SMS;UF;CIDADE',
            'ana@exemplo.com;Ana;;+5511987654321;SP;Santos',
        ]);
});

it('escapes semicolons and quotes in names', function () {
    loginAsManager();
    $contact = Contact::factory()->create(['name' => 'Ana "Anita" Souza;Neta', 'city' => 'Foz; do "Iguaçu"']);
    ContactEmail::factory()->create(['contact_id' => $contact->id, 'email' => 'ana@exemplo.com']);

    $body = $this->get(route('marketing.export-emails'))->streamedContent();
    $rows = array_map(fn ($l) => str_getcsv($l, ';'), explode("\n", trim(substr($body, 3))));

    expect($body)->toContain('"""Anita"" Souza;Neta"')
        ->and($rows[1][1])->toBe('Ana')
        ->and($rows[1][2])->toBe('"Anita" Souza;Neta')
        ->and($rows[1][5])->toBe('Foz; do "Iguaçu"');
});

it('still exports the whole base, six fields per line', function () {
    loginAsManager();
    ContactEmail::factory()->create(['contact_id' => Contact::factory()->create()->id, 'email' => 'a@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => Contact::factory()->create(['uf' => 'RJ'])->id, 'email' => 'b@exemplo.com']);

    $lines = explode("\n", trim(substr($this->get(route('marketing.export-emails'))->streamedContent(), 3)));

    expect($lines)->toHaveCount(3);

    foreach ($lines as $line) {
        expect(str_getcsv($line, ';', '"', ''))->toHaveCount(6);
    }
});

it('names the file after the product name, changing with app.name', function () {
    loginAsManager();
    $day = LocalTime::now()->format('Y-m-d');
    $name = fn (): string => (string) $this->get(route('marketing.export-emails'))->headers->get('content-disposition');

    config(['app.name' => 'Lara.IA']);
    $first = $name();

    config(['app.name' => 'Outro Produto']);
    $second = $name();

    expect($first)->toContain("emails-laraia-{$day}.csv")
        ->and($second)->toContain("emails-outro-produto-{$day}.csv")
        ->and($first.$second)->not->toContain('lara'.'-atende')
        ->and($first.$second)->not->toContain('clientes-');
});
