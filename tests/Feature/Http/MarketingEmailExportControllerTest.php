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
    $ana = Contact::factory()->create(['name' => 'Ana', 'phone' => '+5511987654321', 'uf' => 'SP', 'city' => 'Santos']);
    ContactEmail::factory()->create(['contact_id' => $ana->id, 'email' => 'ana@exemplo.com']);
    $refused = Contact::factory()->create(['marketing_consent' => MarketingConsent::Refused]);
    ContactEmail::factory()->create(['contact_id' => $refused->id, 'email' => 'nao@exemplo.com']);

    $response = $this->get(route('marketing.export-emails'));
    $response->assertOk();
    $body = $response->streamedContent();

    expect($response->headers->get('content-disposition'))->toContain('emails-lara-atende-'.LocalTime::now()->format('Y-m-d').'.csv')
        ->and($response->headers->get('content-type'))->toContain('text/csv')
        ->and(str_starts_with($body, "\xEF\xBB\xBF"))->toBeTrue()
        ->and(explode("\n", trim(substr($body, 3))))->toBe([
            'EMAIL;NOME;SOBRENOME;SMS;UF;CIDADE;CLIENTE;TIPO_CLIENTE;TRANSFERS',
            'ana@exemplo.com;Ana;;+5511987654321;SP;Santos;NAO;;',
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

it('still exports the whole base, clients included', function () {
    loginAsManager();
    ContactEmail::factory()->create(['contact_id' => Contact::factory()->create()->id, 'email' => 'a@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => Contact::factory()->laraTransferClient(2)->create()->id, 'email' => 'b@exemplo.com']);

    $lines = explode("\n", trim(substr($this->get(route('marketing.export-emails'))->streamedContent(), 3)));

    expect($lines)->toHaveCount(3)
        ->and($lines[2])->toEndWith(';SIM;PF;2');
});
