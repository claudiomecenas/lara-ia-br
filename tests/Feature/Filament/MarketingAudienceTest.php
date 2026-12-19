<?php

use App\Enums\ContactEmailAlert;
use App\Enums\ContactSource;
use App\Enums\LaraTransferClientType;
use App\Enums\MarketingConsent;
use App\Filament\Pages\Chat;
use App\Filament\Pages\MarketingAudience;
use App\Filament\Pages\Widgets\MarketingAudienceStats;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\Conversation;
use App\Support\LocalTime;
use Livewire\Livewire;

function lead(array $contact = [], ?Closure $conversations = null): Contact
{
    $contact = Contact::factory()->create($contact);
    ($conversations ?? fn (Contact $c) => Conversation::factory()->create(['contact_id' => $c->id]))($contact);

    return $contact;
}

it('lists real contacts without needing a conversation, leaving out refused, simulation and trashed', function () {
    loginAsAttendant();

    $talked = lead();
    $silent = Contact::factory()->create();
    $client = Contact::factory()->laraTransferClient()->create();
    $refused = lead(['marketing_consent' => MarketingConsent::Refused]);
    $simulation = lead(['is_simulation' => true]);
    $trashed = lead();
    $trashed->delete();

    Livewire::test(MarketingAudience::class)
        ->assertCanSeeTableRecords([$talked, $silent, $client])
        ->assertCanNotSeeTableRecords([$refused, $simulation, $trashed]);
});

it('filters by email: with and without (pending bell alert is out of without)', function () {
    loginAsAttendant();

    $without = lead();
    $with = lead();
    ContactEmail::factory()->create(['contact_id' => $with->id]);
    $otherContact = lead();
    ContactEmail::factory()->create(['contact_id' => $otherContact->id, 'alert' => ContactEmailAlert::OtherContact, 'removed_at' => null]);
    $bellTypo = lead();
    ContactEmail::factory()->create([
        'contact_id' => $bellTypo->id,
        'alert' => ContactEmailAlert::SuspectedTypo,
        'alert_conversation_id' => $bellTypo->conversations()->value('id'),
    ]);
    $historyTypo = lead();
    ContactEmail::factory()->create(['contact_id' => $historyTypo->id, 'alert' => ContactEmailAlert::SuspectedTypo, 'alert_conversation_id' => null]);
    $removed = lead();
    ContactEmail::factory()->removed()->create(['contact_id' => $removed->id]);

    Livewire::test(MarketingAudience::class)
        ->filterTable('email', false)
        ->assertCanSeeTableRecords([$without, $historyTypo, $removed])
        ->assertCanNotSeeTableRecords([$with, $otherContact, $bellTypo])
        ->filterTable('email', true)
        ->assertCanSeeTableRecords([$with, $otherContact])
        ->assertCanNotSeeTableRecords([$without]);
});

it('filters clients and non clients', function () {
    loginAsAttendant();

    $client = Contact::factory()->laraTransferClient()->create();
    $other = Contact::factory()->create();

    Livewire::test(MarketingAudience::class)
        ->filterTable('client', true)
        ->assertCanSeeTableRecords([$client])
        ->assertCanNotSeeTableRecords([$other])
        ->filterTable('client', false)
        ->assertCanSeeTableRecords([$other])
        ->assertCanNotSeeTableRecords([$client]);
});

it('filters by client type, including clients without a type', function () {
    loginAsAttendant();

    $pf = Contact::factory()->laraTransferClient(1, LaraTransferClientType::PF)->create();
    $pj = Contact::factory()->laraTransferClient(1, LaraTransferClientType::PJ)->create();
    $untyped = Contact::factory()->laraTransferClient()->create(['laratransfer_client_type' => null]);
    $notClient = Contact::factory()->create();

    Livewire::test(MarketingAudience::class)
        ->filterTable('client_type', ['PJ'])
        ->assertCanSeeTableRecords([$pj])
        ->assertCanNotSeeTableRecords([$pf, $untyped, $notClient])
        ->filterTable('client_type', ['none'])
        ->assertCanSeeTableRecords([$untyped])
        ->assertCanNotSeeTableRecords([$pf, $pj, $notClient])
        ->filterTable('client_type', ['PF', 'none'])
        ->assertCanSeeTableRecords([$pf, $untyped])
        ->assertCanNotSeeTableRecords([$pj, $notClient]);
});

it('filters by traveled', function () {
    loginAsAttendant();

    $traveled = Contact::factory()->laraTransferClient(3)->create();
    $never = Contact::factory()->laraTransferClient(0)->create();
    $notClient = Contact::factory()->create();

    Livewire::test(MarketingAudience::class)
        ->filterTable('traveled', true)
        ->assertCanSeeTableRecords([$traveled])
        ->assertCanNotSeeTableRecords([$never, $notClient])
        ->filterTable('traveled', false)
        ->assertCanSeeTableRecords([$never])
        ->assertCanNotSeeTableRecords([$traveled, $notClient]);
});

it('filters by state and source', function () {
    loginAsAttendant();

    $sp = Contact::factory()->create(['uf' => 'SP', 'source' => ContactSource::JetSales]);
    $rj = Contact::factory()->create(['uf' => 'RJ', 'source' => ContactSource::Manual]);

    Livewire::test(MarketingAudience::class)
        ->filterTable('uf', ['SP'])
        ->assertCanSeeTableRecords([$sp])
        ->assertCanNotSeeTableRecords([$rj])
        ->resetTableFilters()
        ->filterTable('source', 'manual')
        ->assertCanSeeTableRecords([$rj])
        ->assertCanNotSeeTableRecords([$sp]);
});

it('filters by having talked here: periods, ever and never', function () {
    loginAsAttendant();

    $inside = lead([], fn (Contact $c) => Conversation::factory()->create(['contact_id' => $c->id, 'last_message_at' => now()->subDays(10)]));
    $outside = lead([], fn (Contact $c) => Conversation::factory()->create(['contact_id' => $c->id, 'last_message_at' => now()->subDays(60)]));
    $legacyOnly = lead([], fn (Contact $c) => Conversation::factory()->legacy()->create(['contact_id' => $c->id]));
    $never = Contact::factory()->create();

    Livewire::test(MarketingAudience::class)
        ->filterTable('talked', '30')
        ->assertCanSeeTableRecords([$inside])
        ->assertCanNotSeeTableRecords([$outside, $never, $legacyOnly])
        ->filterTable('talked', '90')
        ->assertCanSeeTableRecords([$inside, $outside])
        ->filterTable('talked', 'ever')
        ->assertCanSeeTableRecords([$inside, $outside])
        ->assertCanNotSeeTableRecords([$never, $legacyOnly])
        ->filterTable('talked', 'never')
        ->assertCanSeeTableRecords([$never, $legacyOnly])
        ->assertCanNotSeeTableRecords([$inside, $outside]);
});

it('combines clients with email', function () {
    loginAsAttendant();

    $clientWith = Contact::factory()->laraTransferClient()->create();
    ContactEmail::factory()->create(['contact_id' => $clientWith->id]);
    $clientWithout = Contact::factory()->laraTransferClient()->create();
    $otherWith = Contact::factory()->create();
    ContactEmail::factory()->create(['contact_id' => $otherWith->id]);

    Livewire::test(MarketingAudience::class)
        ->filterTable('client', true)
        ->filterTable('email', true)
        ->assertCanSeeTableRecords([$clientWith])
        ->assertCanNotSeeTableRecords([$clientWithout, $otherWith]);
});

it('orders by the latest real activity, ignoring legacy dates, with never-talked last', function () {
    loginAsAttendant();

    $never = Contact::factory()->create();
    $old = lead([], fn (Contact $c) => Conversation::factory()->create(['contact_id' => $c->id, 'last_message_at' => now()->subDays(10)]));
    $recent = lead([], fn (Contact $c) => Conversation::factory()->create(['contact_id' => $c->id, 'last_message_at' => now()->subDay()]));
    $legacyNewer = lead([], function (Contact $c) {
        Conversation::factory()->create(['contact_id' => $c->id, 'last_message_at' => now()->subDays(5)]);
        Conversation::factory()->legacy()->create(['contact_id' => $c->id, 'last_message_at' => now()]);
    });

    Livewire::test(MarketingAudience::class)
        ->assertCanSeeTableRecords([$recent, $legacyNewer, $old, $never], inOrder: true);
});

it('shows the client, transfers and email columns', function () {
    loginAsAttendant();

    $client = Contact::factory()->laraTransferClient(4, LaraTransferClientType::PJ)->create(['email' => 'ana@exemplo.test']);
    ContactEmail::factory()->create(['contact_id' => $client->id]);
    $untyped = Contact::factory()->laraTransferClient(0)->create(['laratransfer_client_type' => null]);
    $other = Contact::factory()->create();

    Livewire::test(MarketingAudience::class)
        ->assertTableColumnStateSet('laratransfer_client_type', 'Pessoa Jurídica', $client)
        ->assertTableColumnStateSet('laratransfer_client_type', 'Cliente', $untyped)
        ->assertTableColumnStateSet('laratransfer_client_type', '—', $other)
        ->assertTableColumnStateSet('laratransfer_transfers', 4, $client)
        ->assertTableColumnStateSet('email', 'ana@exemplo.test +1', $client);
});

it('opens the most recent real conversation, only for contacts that have one', function () {
    loginAsAttendant();

    $newest = null;
    $contact = lead([], function (Contact $c) use (&$newest) {
        Conversation::factory()->create(['contact_id' => $c->id, 'last_message_at' => now()->subDays(3)]);
        $newest = Conversation::factory()->closed()->create(['contact_id' => $c->id, 'last_message_at' => now()->subDay()]);
        Conversation::factory()->legacy()->create(['contact_id' => $c->id, 'last_message_at' => now()]);
    });
    $silent = Contact::factory()->create();

    Livewire::test(MarketingAudience::class)
        ->assertTableActionHasUrl('open', Chat::getUrl(['conversa' => $newest->id]), $contact)
        ->assertTableActionHidden('open', $silent);
});

it('shows the empty state', function () {
    loginAsAttendant();

    Livewire::test(MarketingAudience::class)->assertSee('Nenhum contato neste filtro');
});

it('shows the export button only to who may export', function (bool $manager) {
    $manager ? loginAsManager() : loginAsAttendant();

    $test = Livewire::test(MarketingAudience::class);

    $manager ? $test->assertActionVisible('export') : $test->assertActionHidden('export');
})->with([[true], [false]]);

it('lets an attendant view the page', function () {
    loginAsAttendant();

    $this->get(MarketingAudience::getUrl())->assertOk()->assertSee('Público');
});

it('redirects the old address to the page with Sem e-mail applied', function () {
    loginAsAttendant();

    $without = Contact::factory()->create();
    $with = Contact::factory()->create();
    ContactEmail::factory()->create(['contact_id' => $with->id]);

    $this->get('/admin/marketing/contatos-sem-email')->assertRedirect('/admin/marketing/publico?filters%5Bemail%5D%5Bvalue%5D=0');

    Livewire::withQueryParams(['filters' => ['email' => ['value' => '0']]])
        ->test(MarketingAudience::class)
        ->assertCanSeeTableRecords([$without])
        ->assertCanNotSeeTableRecords([$with]);
});

it('counts recurring clients as the ones with two or more trips', function () {
    Contact::factory()->laraTransferClient(0)->create();
    Contact::factory()->laraTransferClient(1)->create();
    $twice = Contact::factory()->laraTransferClient(2)->create();
    $often = Contact::factory()->laraTransferClient(7)->create();
    Contact::factory()->create();

    expect(Contact::query()->recurringClient()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$twice->id, $often->id])->sort()->values()->all());
});

it('stats follow the table filters', function () {
    loginAsAttendant();

    $client = Contact::factory()->laraTransferClient()->create();
    ContactEmail::factory()->create(['contact_id' => $client->id]);
    Contact::factory()->laraTransferClient(2)->create();
    Contact::factory()->laraTransferClient(0)->create();
    $other = Contact::factory()->create();
    ContactEmail::factory()->create(['contact_id' => $other->id]);

    Livewire::test(MarketingAudienceStats::class)
        ->assertSeeInOrder(['Contatos', '4', 'Contatos com e-mail', '2', 'Clientes', '3', 'Clientes c/ e-mail', '1', 'Clientes recorrentes', '1']);

    Livewire::test(MarketingAudienceStats::class, [
        'tableFilters' => ['client' => ['value' => '0']],
    ])->assertSeeInOrder(['Contatos', '1', 'Contatos com e-mail', '1', 'Clientes', '0', 'Clientes c/ e-mail', '0', 'Clientes recorrentes', '0']);
});

it('shows the share of B2C, B2B, international and untyped clients, adding up to 100%, following the filters', function () {
    loginAsAttendant();

    Contact::factory()->laraTransferClient(1, LaraTransferClientType::PF)->count(3)->create();
    Contact::factory()->laraTransferClient(1, LaraTransferClientType::PJ)->create();
    Contact::factory()->laraTransferClient(1, LaraTransferClientType::Partners)->create();
    Contact::factory()->laraTransferClient(1, LaraTransferClientType::International)->create();
    Contact::factory()->laraTransferClient()->create(['laratransfer_client_type' => null]);
    Contact::factory()->create();

    Livewire::test(MarketingAudienceStats::class)
        ->assertSeeInOrder([
            'Clientes B2C', '42,9%', '3 clientes · Pessoa Física',
            'Clientes B2B', '28,6%', '2 clientes · PJ e parceiros',
            'Clientes internacionais', '14,3%', '1 cliente',
            'Indeterminado', '14,3%', '1 cliente · sem tipo no LaraTransfer',
        ]);

    Livewire::test(MarketingAudienceStats::class, [
        'tableFilters' => ['client' => ['value' => '0']],
    ])->assertSeeInOrder(['Clientes B2C', '0%', 'Clientes B2B', '0%', 'Clientes internacionais', '0%', 'Indeterminado', '0%']);
});

/** @return array{name: string, lines: list<string>} */
function exportDownload($test): array
{
    $test->callAction('export')->assertFileDownloaded();
    $body = base64_decode((string) data_get($test->effects, 'download.content'));

    return [
        'name' => (string) data_get($test->effects, 'download.name'),
        'lines' => explode("\n", trim(substr($body, 3))),
    ];
}

it('exports what the table shows: the client filter cuts the rows and names the file', function () {
    loginAsManager();
    $client = Contact::factory()->laraTransferClient(3, LaraTransferClientType::Partners)->create(['name' => 'Cliente Um']);
    $plain = Contact::factory()->create(['name' => 'Nao Cliente']);
    ContactEmail::factory()->create(['contact_id' => $client->id, 'email' => 'cliente@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $plain->id, 'email' => 'plain@exemplo.com']);
    $day = LocalTime::now()->format('Y-m-d');

    $clients = exportDownload(Livewire::test(MarketingAudience::class)->filterTable('client', true));
    expect($clients['name'])->toBe("emails-lara-atende-clientes-{$day}.csv")
        ->and($clients['lines'])->toHaveCount(2)
        ->and($clients['lines'][1])->toStartWith('cliente@exemplo.com;Cliente;Um;')
        ->and($clients['lines'][1])->toEndWith(';SIM;PARCEIRO;3');

    $others = exportDownload(Livewire::test(MarketingAudience::class)->filterTable('client', false));
    expect($others['name'])->toBe("emails-lara-atende-nao-clientes-{$day}.csv")
        ->and($others['lines'])->toHaveCount(2)
        ->and($others['lines'][1])->toStartWith('plain@exemplo.com;');

    $all = exportDownload(Livewire::test(MarketingAudience::class));
    expect($all['name'])->toBe("emails-lara-atende-{$day}.csv")
        ->and($all['lines'])->toHaveCount(3);
});

it('exports only what the search finds', function () {
    loginAsManager();
    $ana = Contact::factory()->create(['name' => 'Ana Exportada']);
    $bia = Contact::factory()->create(['name' => 'Bia Fora']);
    ContactEmail::factory()->create(['contact_id' => $ana->id, 'email' => 'ana@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $bia->id, 'email' => 'bia@exemplo.com']);

    $csv = exportDownload(Livewire::test(MarketingAudience::class)->searchTable('Ana'));

    expect($csv['lines'])->toHaveCount(2)
        ->and($csv['lines'][1])->toStartWith('ana@exemplo.com;');
});
