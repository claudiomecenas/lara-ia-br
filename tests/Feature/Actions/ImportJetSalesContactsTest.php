<?php

use App\Actions\Contacts\ImportJetSalesContacts;
use App\Enums\ContactSource;
use App\Events\ConversationChanged;
use App\Events\ConversationClosedByAi;
use App\Events\ConversationHandedOff;
use App\Events\MessageReceived;
use App\Events\StagesChanged;
use App\Models\Contact;
use App\Support\JetSales\ImportReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;

beforeEach(fn () => CarbonImmutable::setTestNow('2026-11-10 15:00:00'));

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * A raw JetSales row, as the spreadsheet reader yields it. Data is invented.
 *
 * @return array<string, string|null>
 */
function jetsalesRaw(array $overrides = []): array
{
    return array_merge([
        'id' => '10', 'name' => 'Ana Lima', 'number' => '5511987654321', 'email' => 'ana@exemplo.test',
        'pushname' => 'Ana', 'isGroup' => '0', 'createdAt' => '45502.52015', 'tags' => 'vip',
    ], $overrides);
}

function importJetSales(array $rows, bool $dryRun = false): ImportReport
{
    return app(ImportJetSalesContacts::class)->handle($rows, $dryRun);
}

function jetsalesIds(Contact $contact): array
{
    return collect($contact->jetsales_data)->pluck('id')->sort()->values()->all();
}

it('creates a new contact with everything the row brings', function () {
    $row = jetsalesRaw(['number' => '557999887766']);

    $report = importJetSales([$row]);

    $contact = Contact::sole();
    expect($contact->phone)->toBe('+5579999887766')
        ->and($contact->name)->toBe('Ana Lima')
        ->and($contact->email)->toBe('ana@exemplo.test')
        ->and($contact->uf)->toBe('SE')
        ->and($contact->source)->toBe(ContactSource::JetSales)
        ->and($contact->jetsales_id)->toBe(10)
        ->and($contact->jetsales_data)->toEqual([$row])
        ->and($contact->created_at->toIso8601String())->toBe('2024-07-29T12:29:01+00:00')
        ->and($report->read)->toBe(1)
        ->and($report->created)->toBe(1)
        ->and($report->enriched)->toBe(0);
});

it('merges two rows of the same canonical phone into one contact, keeping the oldest id and date', function () {
    $report = importJetSales([
        jetsalesRaw(['id' => '20', 'number' => '5511987654321', 'name' => 'Ana Nova', 'createdAt' => '45800']),
        jetsalesRaw(['id' => '99', 'number' => '5521912345678', 'name' => 'Outro Lead']),
        jetsalesRaw(['id' => '10', 'number' => '551187654321', 'name' => 'Ana Antiga', 'createdAt' => '45502.52015']),
    ]);

    $ana = Contact::query()->where('phone', '+5511987654321')->sole();
    expect(Contact::count())->toBe(2)
        ->and($ana->jetsales_id)->toBe(10)
        ->and($ana->name)->toBe('Ana Antiga')
        ->and(jetsalesIds($ana))->toBe(['10', '20'])
        ->and($ana->created_at->year)->toBe(2024)
        ->and($report->read)->toBe(3)
        ->and($report->created)->toBe(2);
});

it('sorts rows without a date after the dated ones when choosing the oldest', function () {
    importJetSales([
        jetsalesRaw(['id' => '5', 'number' => '5511987654321', 'createdAt' => null]),
        jetsalesRaw(['id' => '30', 'number' => '551187654321', 'createdAt' => '45800']),
    ]);

    $contact = Contact::sole();
    expect($contact->jetsales_id)->toBe(30)
        ->and($contact->created_at->year)->toBe(2025);
});

it('skips groups, invalid phones and invalid ids and lists their numbers', function () {
    $report = importJetSales([
        jetsalesRaw(['id' => '1', 'number' => '120363000000000001', 'isGroup' => '1']),
        jetsalesRaw(['id' => '2', 'number' => '0']),
        jetsalesRaw(['id' => '0', 'number' => '5511912340000']),
        jetsalesRaw(['id' => '', 'number' => '5511912340001']),
        jetsalesRaw(['id' => '3', 'number' => '5511987654321']),
    ]);

    expect(Contact::count())->toBe(1)
        ->and($report->read)->toBe(5)
        ->and($report->created)->toBe(1)
        ->and($report->skipped)->toBe([
            'group' => ['120363000000000001'],
            'invalid_phone' => ['0'],
            'invalid_id' => ['5511912340000', '5511912340001'],
        ]);
});

it('skips a repeated JetSales id instead of tying it to two contacts', function () {
    $report = importJetSales([
        jetsalesRaw(['id' => '7', 'number' => '5511987654321']),
        jetsalesRaw(['id' => '7', 'number' => '5521912345678']),
    ]);

    expect(Contact::count())->toBe(1)
        ->and(Contact::sole()->phone)->toBe('+5511987654321')
        ->and($report->skipped)->toBe(['duplicate_id' => ['5521912345678']]);
});

it('enriches a contact that already wrote in, keeping its name and email', function () {
    $carlos = Contact::factory()->whatsapp()->create([
        'name' => 'Carlos', 'phone' => '+5511987654321', 'email' => 'carlos@exemplo.test',
    ]);

    $report = importJetSales([jetsalesRaw(['name' => 'Carlos Souza', 'email' => 'outro@exemplo.test'])]);

    $carlos->refresh();
    expect(Contact::count())->toBe(1)
        ->and($carlos->name)->toBe('Carlos')
        ->and($carlos->email)->toBe('carlos@exemplo.test')
        ->and($carlos->created_at->year)->toBe(2024)
        ->and($carlos->source)->toBe(ContactSource::JetSales)
        ->and($carlos->jetsales_id)->toBe(10)
        ->and(jetsalesIds($carlos))->toBe(['10'])
        ->and($report->enriched)->toBe(1)
        ->and($report->created)->toBe(0);
});

it('fills a missing email and keeps the older creation date of the existing contact', function () {
    $contact = Contact::factory()->whatsapp()->create([
        'name' => 'Carlos', 'phone' => '+5511987654321', 'email' => null, 'created_at' => '2023-01-05 10:00:00',
    ]);

    importJetSales([jetsalesRaw()]);

    $contact->refresh();
    expect($contact->email)->toBe('ana@exemplo.test')
        ->and($contact->created_at->toDateString())->toBe('2023-01-05');
});

it('replaces a placeholder name with the useful JetSales name', function () {
    $contact = Contact::factory()->whatsapp()->create(['name' => '+55 (11) 98765-4321', 'phone' => '+5511987654321']);

    importJetSales([jetsalesRaw(['name' => 'Beatriz Rocha'])]);

    expect($contact->refresh()->name)->toBe('Beatriz Rocha');
});

it('does not replace a placeholder name when the JetSales name is not useful either', function () {
    $contact = Contact::factory()->whatsapp()->create(['name' => '+5511987654321', 'phone' => '+5511987654321']);

    importJetSales([jetsalesRaw(['name' => '5511987654321', 'pushname' => ''])]);

    expect($contact->refresh()->name)->toBe('+5511987654321');
});

it('keeps names edited in Lara Atende on a second run', function () {
    importJetSales([jetsalesRaw()]);
    Contact::sole()->update(['name' => 'Ana Editada', 'email' => 'editado@exemplo.test']);

    $report = importJetSales([jetsalesRaw()]);

    $contact = Contact::sole();
    expect($contact->name)->toBe('Ana Editada')
        ->and($contact->email)->toBe('editado@exemplo.test')
        ->and($report->alreadyImported)->toBe(1)
        ->and($report->created)->toBe(0)
        ->and($report->enriched)->toBe(0);
});

it('merges the JetSales rows by id on a second run and never removes one', function () {
    importJetSales([
        jetsalesRaw(['id' => '10', 'number' => '551187654321']),
        jetsalesRaw(['id' => '20', 'number' => '5511987654321', 'createdAt' => '45800']),
    ]);

    importJetSales([
        jetsalesRaw(['id' => '10', 'number' => '551187654321', 'tags' => 'cliente']),
        jetsalesRaw(['id' => '30', 'number' => '5511987654321', 'createdAt' => '45900']),
    ]);

    $contact = Contact::sole();
    $byId = collect($contact->jetsales_data)->keyBy('id');
    expect(jetsalesIds($contact))->toBe(['10', '20', '30'])
        ->and($byId['10']['tags'])->toBe('cliente')
        ->and($contact->jetsales_id)->toBe(10);
});

it('finds an imported contact by a JetSales id kept in its rows even after its phone changed', function () {
    importJetSales([
        jetsalesRaw(['id' => '10', 'number' => '551187654321']),
        jetsalesRaw(['id' => '20', 'number' => '5511987654321', 'createdAt' => '45800']),
    ]);
    Contact::sole()->update(['phone' => '+5511900001111']);

    $report = importJetSales([jetsalesRaw(['id' => '20', 'number' => '5511987654321', 'tags' => 'novo'])]);

    expect(Contact::count())->toBe(1)
        ->and($report->alreadyImported)->toBe(1)
        ->and(collect(Contact::sole()->jetsales_data)->keyBy('id')['20']['tags'])->toBe('novo');
});

it('enriches a trashed contact and leaves it in the trash', function () {
    $contact = Contact::factory()->whatsapp()->create(['name' => 'Carlos', 'phone' => '+5511987654321']);
    $contact->delete();

    $report = importJetSales([jetsalesRaw()]);

    $contact = Contact::withTrashed()->sole();
    expect($contact->trashed())->toBeTrue()
        ->and($contact->jetsales_id)->toBe(10)
        ->and($report->enriched)->toBe(1)
        ->and($report->trashed)->toBe(1)
        ->and($report->created)->toBe(0);
});

it('skips a phone taken by a simulator contact instead of touching it', function () {
    $simulated = Contact::factory()->simulation()->create(['phone' => '+5511900000001']);

    $report = importJetSales([jetsalesRaw(['number' => '5511900000001'])]);

    expect(Contact::count())->toBe(1)
        ->and($simulated->refresh()->jetsales_id)->toBeNull()
        ->and($report->skipped)->toBe(['simulation_phone' => ['5511900000001']]);
});

it('uses the import time for a row without date and counts it', function () {
    $report = importJetSales([jetsalesRaw(['createdAt' => ''])]);

    expect(Contact::sole()->created_at->toDateTimeString())->toBe('2026-11-10 15:00:00')
        ->and($report->withoutDate)->toBe(1);
});

it('counts the discarded emails', function () {
    $report = importJetSales([
        jetsalesRaw(['id' => '1', 'email' => 'sem-arroba']),
        jetsalesRaw(['id' => '2', 'number' => '5521912345678', 'email' => '']),
    ]);

    expect($report->emailsDiscarded)->toBe(1)
        ->and(Contact::query()->whereNull('email')->count())->toBe(2);
});

it('writes nothing in dry run and reports the same numbers as the real run', function () {
    Contact::factory()->whatsapp()->create(['name' => 'Carlos', 'phone' => '+5511987654321']);
    $trashed = Contact::factory()->create(['phone' => '+5531912345678']);
    $trashed->delete();
    $rows = [
        jetsalesRaw(['id' => '10']),
        jetsalesRaw(['id' => '11', 'number' => '551187654321', 'createdAt' => '45800']),
        jetsalesRaw(['id' => '12', 'number' => '5521912345678', 'email' => 'ruim']),
        jetsalesRaw(['id' => '13', 'number' => '5531912345678', 'createdAt' => null]),
        jetsalesRaw(['id' => '14', 'number' => '0']),
        jetsalesRaw(['id' => '15', 'number' => '120363000000000001', 'isGroup' => '1']),
    ];
    $before = Contact::withTrashed()->orderBy('id')->get()->toArray();

    $dry = importJetSales($rows, dryRun: true);

    expect(Contact::withTrashed()->orderBy('id')->get()->toArray())->toBe($before);

    $real = importJetSales($rows);

    expect(get_object_vars($dry))->toEqual(get_object_vars($real))
        ->and($real->created)->toBe(1)
        ->and($real->enriched)->toBe(2)
        ->and($real->trashed)->toBe(1)
        ->and(Contact::withTrashed()->count())->toBe(3);
});

it('fires no real-time event', function () {
    Event::fake([ConversationChanged::class, StagesChanged::class, MessageReceived::class, ConversationHandedOff::class, ConversationClosedByAi::class]);
    Contact::factory()->whatsapp()->create(['name' => 'Carlos', 'phone' => '+5511987654321']);

    importJetSales([jetsalesRaw(), jetsalesRaw(['id' => '11', 'number' => '5521912345678'])]);

    Event::assertNothingDispatched();
});

it('handles once a contact reached both by a JetSales id and by the phone of another group', function () {
    importJetSales([jetsalesRaw(['id' => '10', 'number' => '5511987654321'])]);
    Contact::sole()->update(['phone' => '+5521912345678']);
    $rows = [
        jetsalesRaw(['id' => '10', 'number' => '5511987654321']),
        jetsalesRaw(['id' => '40', 'number' => '5521912345678']),
    ];

    $dry = importJetSales($rows, dryRun: true);
    $real = importJetSales($rows);

    expect(get_object_vars($dry))->toEqual(get_object_vars($real))
        ->and(Contact::count())->toBe(1)
        ->and($real->alreadyImported)->toBe(1)
        ->and($real->created)->toBe(0)
        ->and(jetsalesIds(Contact::sole()))->toBe(['10', '40']);
});
