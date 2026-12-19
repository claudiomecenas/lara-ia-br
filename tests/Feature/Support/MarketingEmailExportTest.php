<?php

use App\Enums\ContactEmailAlert;
use App\Enums\LaraTransferClientType;
use App\Enums\MarketingConsent;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Support\LocalTime;
use App\Support\MarketingEmailExport;
use Illuminate\Database\Eloquent\Builder;

function exportedRows(?Builder $contacts = null): array
{
    return iterator_to_array(MarketingEmailExport::rows($contacts), false);
}

it('exports one row per active email with the Brevo attributes', function () {
    $contact = Contact::factory()->create(['name' => 'Ana Maria de Souza', 'phone' => '+5511987654321', 'uf' => 'SP', 'city' => 'Santos']);
    ContactEmail::factory()->create(['contact_id' => $contact->id, 'email' => 'ana@exemplo.com']);

    expect(exportedRows())->toBe([[
        'EMAIL' => 'ana@exemplo.com',
        'NOME' => 'Ana',
        'SOBRENOME' => 'Maria de Souza',
        'SMS' => '+5511987654321',
        'UF' => 'SP',
        'CIDADE' => 'Santos',
        'CLIENTE' => 'NAO',
        'TIPO_CLIENTE' => '',
        'TRANSFERS' => '',
    ]]);
});

it('leaves the last name empty for a one word name and both empty for no name', function () {
    $ana = Contact::factory()->create(['name' => 'Ana']);
    $blank = Contact::factory()->create(['name' => '  ']);
    ContactEmail::factory()->create(['contact_id' => $ana->id, 'email' => 'a@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $blank->id, 'email' => 'b@exemplo.com']);

    $rows = collect(exportedRows())->keyBy('EMAIL');

    expect($rows['a@exemplo.com']['NOME'])->toBe('Ana')
        ->and($rows['a@exemplo.com']['SOBRENOME'])->toBe('')
        ->and($rows['b@exemplo.com']['NOME'])->toBe('')
        ->and($rows['b@exemplo.com']['SOBRENOME'])->toBe('');
});

it('does not repeat an email: the lowest contact id wins', function () {
    $first = Contact::factory()->create(['name' => 'Primeiro Contato']);
    $second = Contact::factory()->create(['name' => 'Segundo Contato']);
    ContactEmail::factory()->create(['contact_id' => $second->id, 'email' => 'mesmo@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $first->id, 'email' => 'mesmo@exemplo.com']);

    $rows = exportedRows();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['NOME'])->toBe('Primeiro');
});

it('leaves out simulation, trashed, refused, removed and unreviewed typo', function () {
    $mk = fn (array $attrs, array $email = []) => ContactEmail::factory()->create(['contact_id' => Contact::factory()->create($attrs)->id] + $email + ['email' => fake()->unique()->userName().'@exemplo.com']);

    $mk([], ['email' => 'ok@exemplo.com']);
    $mk(['is_simulation' => true]);
    $trashed = $mk([]);
    $trashed->contact->delete();
    $mk(['marketing_consent' => MarketingConsent::Refused]);
    $mk([], ['removed_at' => now()]);
    $mk([], ['alert' => ContactEmailAlert::SuspectedTypo, 'reviewed_at' => null]);
    $mk([], ['email' => 'revisado@exemplo.com', 'alert' => ContactEmailAlert::SuspectedTypo, 'reviewed_at' => now()]);

    expect(collect(exportedRows())->pluck('EMAIL')->sort()->values()->all())->toBe(['ok@exemplo.com', 'revisado@exemplo.com']);
});

it('puts the phone only on the first exported row of a contact (Brevo wants SMS unique)', function () {
    $other = Contact::factory()->create(['name' => 'Bia Lima']);
    $contact = Contact::factory()->create(['name' => 'Ana Souza', 'phone' => '+5511987654321']);
    ContactEmail::factory()->create(['contact_id' => $other->id, 'email' => 'repetido@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $contact->id, 'email' => 'repetido@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $contact->id, 'email' => 'ana@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $contact->id, 'email' => 'ana.souza@exemplo.com']);

    $rows = collect(exportedRows())->keyBy('EMAIL');

    expect($rows['ana@exemplo.com']['SMS'])->toBe('+5511987654321')
        ->and($rows['ana.souza@exemplo.com']['SMS'])->toBe('')
        ->and($rows['ana.souza@exemplo.com']['NOME'])->toBe('Ana');
});

it('strips leading formula characters from name and city', function () {
    $contact = Contact::factory()->create(['name' => ' =+@Ana -Souza', 'city' => '@-=cmd|calc']);
    ContactEmail::factory()->create(['contact_id' => $contact->id, 'email' => 'ana@exemplo.com']);
    $last = Contact::factory()->create(['name' => 'Bia =HYPERLINK("x")']);
    ContactEmail::factory()->create(['contact_id' => $last->id, 'email' => 'bia@exemplo.com']);

    $rows = collect(exportedRows())->keyBy('EMAIL');

    expect($rows['ana@exemplo.com']['NOME'])->toBe('Ana')
        ->and($rows['ana@exemplo.com']['SOBRENOME'])->toBe('Souza')
        ->and($rows['ana@exemplo.com']['CIDADE'])->toBe('cmd|calc')
        ->and($rows['bia@exemplo.com']['SOBRENOME'])->toBe('HYPERLINK("x")')
        ->and($rows['ana@exemplo.com']['SMS'])->toStartWith('+');
});

it('has the nine columns in order', function () {
    expect(MarketingEmailExport::HEADER)->toBe(['EMAIL', 'NOME', 'SOBRENOME', 'SMS', 'UF', 'CIDADE', 'CLIENTE', 'TIPO_CLIENTE', 'TRANSFERS']);
});

it('marks clients with type and transfers, and leaves them empty for non clients', function () {
    $partner = Contact::factory()->laraTransferClient(3, LaraTransferClientType::Partners)->create();
    $untyped = Contact::factory()->laraTransferClient(0)->create(['laratransfer_client_type' => null]);
    $plain = Contact::factory()->create();
    ContactEmail::factory()->create(['contact_id' => $partner->id, 'email' => 'p@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $untyped->id, 'email' => 'u@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $plain->id, 'email' => 'n@exemplo.com']);

    $rows = collect(exportedRows())->keyBy('EMAIL');

    expect($rows['p@exemplo.com'])->toMatchArray(['CLIENTE' => 'SIM', 'TIPO_CLIENTE' => 'PARCEIRO', 'TRANSFERS' => '3'])
        ->and($rows['u@exemplo.com'])->toMatchArray(['CLIENTE' => 'SIM', 'TIPO_CLIENTE' => '', 'TRANSFERS' => '0'])
        ->and($rows['n@exemplo.com'])->toMatchArray(['CLIENTE' => 'NAO', 'TIPO_CLIENTE' => '', 'TRANSFERS' => '']);
});

it('exports only the given contacts, dedupes inside the cut and still applies the base rules', function () {
    $plain = Contact::factory()->create(['name' => 'Nao Cliente']);
    $client = Contact::factory()->laraTransferClient()->create(['name' => 'Cliente Um']);
    $refusedClient = Contact::factory()->laraTransferClient()->create(['marketing_consent' => MarketingConsent::Refused]);
    ContactEmail::factory()->create(['contact_id' => $plain->id, 'email' => 'mesmo@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $client->id, 'email' => 'mesmo@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $plain->id, 'email' => 'so-nao-cliente@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $refusedClient->id, 'email' => 'recusou@exemplo.com']);

    $rows = exportedRows(Contact::query()->client());

    expect(collect($rows)->pluck('EMAIL')->all())->toBe(['mesmo@exemplo.com'])
        ->and($rows[0]['NOME'])->toBe('Cliente')
        ->and($rows[0]['CLIENTE'])->toBe('SIM');
});

it('names the file by the client cut', function () {
    $day = LocalTime::now()->format('Y-m-d');

    expect(MarketingEmailExport::fileName(null))->toBe("emails-lara-atende-{$day}.csv")
        ->and(MarketingEmailExport::fileName(true))->toBe("emails-lara-atende-clientes-{$day}.csv")
        ->and(MarketingEmailExport::fileName(false))->toBe("emails-lara-atende-nao-clientes-{$day}.csv");
});
