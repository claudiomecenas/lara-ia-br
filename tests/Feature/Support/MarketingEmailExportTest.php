<?php

use App\Enums\ContactEmailAlert;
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

it('has the six columns in order and six fields on every row', function () {
    $plain = Contact::factory()->create(['name' => 'Ana Souza', 'uf' => 'SP', 'city' => 'Santos']);
    $bare = Contact::factory()->create(['name' => '', 'uf' => null, 'city' => null]);
    ContactEmail::factory()->create(['contact_id' => $plain->id, 'email' => 'a@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $plain->id, 'email' => 'a2@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $bare->id, 'email' => 'b@exemplo.com']);

    $rows = exportedRows();

    expect(MarketingEmailExport::HEADER)->toBe(['EMAIL', 'NOME', 'SOBRENOME', 'SMS', 'UF', 'CIDADE'])
        ->and($rows)->toHaveCount(3);

    foreach ($rows as $row) {
        expect(array_keys($row))->toBe(MarketingEmailExport::HEADER);
    }
});

it('writes the BOM, the six column header and six fields on every line', function () {
    $contact = Contact::factory()->create(['name' => 'Ana Souza', 'uf' => 'SP', 'city' => 'Santos']);
    ContactEmail::factory()->create(['contact_id' => $contact->id, 'email' => 'a@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $contact->id, 'email' => 'a2@exemplo.com']);

    ob_start();
    MarketingEmailExport::stream()();
    $body = (string) ob_get_clean();
    $lines = explode("\n", trim(substr($body, 3)));

    expect(str_starts_with($body, "\xEF\xBB\xBF"))->toBeTrue()
        ->and($lines[0])->toBe('EMAIL;NOME;SOBRENOME;SMS;UF;CIDADE')
        ->and($lines)->toHaveCount(3);

    foreach ($lines as $line) {
        expect(str_getcsv($line, ';', '"', ''))->toHaveCount(6);
    }
});

it('exports only the given contacts, dedupes inside the cut and still applies the base rules', function () {
    $outside = Contact::factory()->create(['name' => 'Fora Recorte', 'uf' => 'RJ']);
    $inside = Contact::factory()->create(['name' => 'Dentro Recorte', 'uf' => 'SP']);
    $refused = Contact::factory()->create(['uf' => 'SP', 'marketing_consent' => MarketingConsent::Refused]);
    ContactEmail::factory()->create(['contact_id' => $outside->id, 'email' => 'mesmo@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $inside->id, 'email' => 'mesmo@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $outside->id, 'email' => 'so-de-fora@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $refused->id, 'email' => 'recusou@exemplo.com']);

    $rows = exportedRows(Contact::query()->where('uf', 'SP'));

    expect(collect($rows)->pluck('EMAIL')->all())->toBe(['mesmo@exemplo.com'])
        ->and($rows[0]['NOME'])->toBe('Dentro')
        ->and($rows[0]['UF'])->toBe('SP');
});

it('names the file by the product name and the day, with no client cut', function () {
    $day = LocalTime::now()->format('Y-m-d');

    config(['app.name' => 'Lara.IA']);
    $first = MarketingEmailExport::fileName();

    config(['app.name' => 'Outro Produto']);
    $second = MarketingEmailExport::fileName();

    expect($first)->toBe("emails-laraia-{$day}.csv")
        ->and($second)->toBe("emails-outro-produto-{$day}.csv")
        ->and($first.$second)->not->toContain('lara'.'-atende')
        ->and($first.$second)->not->toContain('clientes-');
});
