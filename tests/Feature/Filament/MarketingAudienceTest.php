<?php

use App\Enums\ContactEmailAlert;
use App\Enums\ContactSource;
use App\Enums\MarketingConsent;
use App\Filament\Pages\Chat;
use App\Filament\Pages\MarketingAudience;
use App\Filament\Pages\Widgets\MarketingAudienceStats;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\Conversation;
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

it('has exactly the email, state, talked and source filters', function () {
    loginAsAttendant();

    $filters = Livewire::test(MarketingAudience::class)->instance()->getTable()->getFilters();

    expect(array_keys($filters))->toBe(['email', 'uf', 'talked', 'source']);
});

it('combines state with email', function () {
    loginAsAttendant();

    $spWith = Contact::factory()->create(['uf' => 'SP']);
    ContactEmail::factory()->create(['contact_id' => $spWith->id]);
    $spWithout = Contact::factory()->create(['uf' => 'SP']);
    $rjWith = Contact::factory()->create(['uf' => 'RJ']);
    ContactEmail::factory()->create(['contact_id' => $rjWith->id]);

    Livewire::test(MarketingAudience::class)
        ->filterTable('uf', ['SP'])
        ->filterTable('email', true)
        ->assertCanSeeTableRecords([$spWith])
        ->assertCanNotSeeTableRecords([$spWithout, $rjWith]);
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

it('shows the email column and no client or transfers column', function () {
    loginAsAttendant();

    $contact = Contact::factory()->create(['email' => 'ana@exemplo.test']);
    ContactEmail::factory()->create(['contact_id' => $contact->id]);

    $test = Livewire::test(MarketingAudience::class)
        ->assertTableColumnStateSet('email', 'ana@exemplo.test +1', $contact);

    expect(array_keys($test->instance()->getTable()->getColumns()))
        ->toBe(['name', 'phone', 'email', 'uf', 'last_activity_at']);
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

it('shows exactly two numbers: contacts and contacts with email', function () {
    loginAsAttendant();

    $widget = Livewire::test(MarketingAudienceStats::class)->instance();
    $stats = (fn (): array => $this->getStats())->call($widget);

    expect(array_map(fn ($stat): string => (string) $stat->getLabel(), $stats))
        ->toBe(['Contatos', 'Contatos com e-mail']);
});

it('stats follow the table filters', function () {
    loginAsAttendant();

    $sp = Contact::factory()->create(['uf' => 'SP']);
    ContactEmail::factory()->create(['contact_id' => $sp->id]);
    Contact::factory()->count(2)->create(['uf' => 'SP']);
    $rj = Contact::factory()->create(['uf' => 'RJ']);
    ContactEmail::factory()->create(['contact_id' => $rj->id]);

    Livewire::test(MarketingAudienceStats::class)
        ->assertSeeInOrder(['Contatos', '4', 'Contatos com e-mail', '2'])
        ->assertDontSee('Clientes');

    Livewire::test(MarketingAudienceStats::class, [
        'tableFilters' => ['uf' => ['values' => ['RJ']]],
    ])->assertSeeInOrder(['Contatos', '1', 'Contatos com e-mail', '1']);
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

it('exports what the table shows: the filter cuts the rows and never names the file', function () {
    loginAsManager();
    $sp = Contact::factory()->create(['name' => 'Ana Paulista', 'uf' => 'SP']);
    $rj = Contact::factory()->create(['name' => 'Bia Carioca', 'uf' => 'RJ']);
    ContactEmail::factory()->create(['contact_id' => $sp->id, 'email' => 'ana@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $rj->id, 'email' => 'bia@exemplo.com']);

    $cut = exportDownload(Livewire::test(MarketingAudience::class)->filterTable('uf', ['SP']));
    expect($cut['lines'])->toHaveCount(2)
        ->and($cut['lines'][0])->toBe('EMAIL;NOME;SOBRENOME;SMS;UF;CIDADE')
        ->and($cut['lines'][1])->toStartWith('ana@exemplo.com;Ana;Paulista;');

    $all = exportDownload(Livewire::test(MarketingAudience::class));
    expect($all['lines'])->toHaveCount(3)
        ->and($all['name'])->toBe($cut['name'])
        ->and($all['name'])->not->toContain('clientes-');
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
