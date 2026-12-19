<?php

use App\Actions\Atendimento\ReceiveWhatsappMessage;
use App\Actions\Contacts\SyncLaraTransferClients;
use App\Enums\ContactEmailSource;
use App\Enums\ContactPhoneKind;
use App\Enums\ContactSource;
use App\Enums\LaraTransferClientType;
use App\Enums\LaraTransferPhoneIssue;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\ContactPhone;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Services\LaraTransfer\LaraTransferClient;
use App\Services\LaraTransfer\LaraTransferClientRow;
use App\Services\LaraTransfer\LaraTransferUnavailable;
use App\Support\InboundWhatsappMessage;
use App\Support\LaraTransferSyncReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeLaraTransferClient;

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-11-27 05:30:00');
    $this->fake = new FakeLaraTransferClient;
    app()->instance(LaraTransferClient::class, $this->fake);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function ltRow(
    int $id,
    ?string $phone,
    string $name = 'Cliente Exemplo',
    ?string $email = null,
    ?string $city = null,
    ?string $state = null,
    ?LaraTransferClientType $type = LaraTransferClientType::PF,
    int $transfers = 1,
): LaraTransferClientRow {
    return new LaraTransferClientRow($id, $name, $phone, $phone ?? '123', $email, $city, $state, $type, $transfers);
}

/**
 * @param  list<LaraTransferClientRow>  $rows
 */
function syncClients(array $rows, bool $dryRun = false, int $perPage = 500): LaraTransferSyncReport
{
    test()->fake->withClientRows($rows, $perPage);

    return app(SyncLaraTransferClients::class)->handle($dryRun);
}

it('marks an existing contact with the client columns and keeps its name', function () {
    $contact = Contact::factory()->create(['phone' => '+5511988029000', 'name' => 'Ana Local']);

    $report = syncClients([ltRow(7, '+5511988029000', name: 'Ana LaraTransfer', type: LaraTransferClientType::PJ, transfers: 3)]);

    $contact->refresh();
    expect($contact->laratransfer_client_id)->toBe(7)
        ->and($contact->laratransfer_transfers)->toBe(3)
        ->and($contact->laratransfer_client_type)->toBe(LaraTransferClientType::PJ)
        ->and($contact->laratransfer_synced_at?->toDateTimeString())->toBe('2026-11-27 05:30:00')
        ->and($contact->name)->toBe('Ana Local')
        ->and($report->read)->toBe(1)
        ->and($report->marked)->toBe(1)
        ->and($report->created)->toBe(0);
});

it('stores an unknown client type as null', function () {
    $contact = Contact::factory()->create(['phone' => '+5511988029000']);

    syncClients([ltRow(7, '+5511988029000', type: null)]);

    expect($contact->refresh()->laratransfer_client_type)->toBeNull()
        ->and($contact->laratransfer_client_id)->toBe(7);
});

it('fills the state from the abbreviation or the name only when the contact has none', function () {
    $foreign = Contact::factory()->create(['phone' => '+14155550100', 'uf' => null]);
    $foreignToo = Contact::factory()->create(['phone' => '+14155550101', 'uf' => null]);
    $rio = Contact::factory()->create(['phone' => '+5521988029000']);

    syncClients([
        ltRow(1, '+14155550100', state: 'sp'),
        ltRow(2, '+14155550101', state: 'São Paulo'),
        ltRow(3, '+5521988029000', state: 'SP'),
    ]);

    expect($foreign->refresh()->uf)->toBe('SP')
        ->and($foreign->uf_is_manual)->toBeFalse()
        ->and($foreignToo->refresh()->uf)->toBe('SP')
        ->and($rio->refresh()->uf)->toBe('RJ');
});

it('keeps a manual state and fills the city only when empty, up to 120 characters', function () {
    $manual = Contact::factory()->create(['phone' => '+5511988029000', 'uf' => 'MG', 'uf_is_manual' => true, 'city' => 'Belo Horizonte']);
    $empty = Contact::factory()->create(['phone' => '+5511988029001', 'city' => null]);

    syncClients([
        ltRow(1, '+5511988029000', city: 'Campinas', state: 'SP'),
        ltRow(2, '+5511988029001', city: str_repeat('a', 130)),
    ]);

    expect($manual->refresh()->uf)->toBe('MG')
        ->and($manual->city)->toBe('Belo Horizonte')
        ->and($empty->refresh()->city)->toBe(str_repeat('a', 120));
});

it('only marks a trashed contact', function () {
    $contact = Contact::factory()->create(['phone' => '+14155550100', 'uf' => null, 'city' => null, 'email' => null]);
    $contact->delete();

    $report = syncClients([ltRow(9, '+14155550100', email: 'ana@exemplo.com.br', city: 'Campinas', state: 'SP')]);

    $contact = Contact::withTrashed()->findOrFail($contact->id);
    expect($contact->laratransfer_client_id)->toBe(9)
        ->and($contact->trashed())->toBeTrue()
        ->and($contact->uf)->toBeNull()
        ->and($contact->city)->toBeNull()
        ->and($contact->email)->toBeNull()
        ->and(ContactEmail::count())->toBe(0)
        ->and(Contact::withTrashed()->count())->toBe(1)
        ->and($report->marked)->toBe(1);
});

it('never matches a simulation contact', function () {
    Contact::factory()->simulation()->create();
    $real = Contact::factory()->create(['phone' => '+5511988029000']);

    syncClients([ltRow(1, '+5511988029000')]);

    expect(Contact::where('is_simulation', true)->whereNotNull('laratransfer_client_id')->exists())->toBeFalse()
        ->and($real->refresh()->laratransfer_client_id)->toBe(1);
});

it('creates the missing contact with the laratransfer source, the mark and the email', function () {
    $report = syncClients([ltRow(5, '+5511988029000', name: 'Bruno Exemplo', email: ' Bruno@Exemplo.com.br ', city: 'Santos', state: 'RJ', transfers: 0)]);

    $contact = Contact::findByPhone('+5511988029000');
    expect($contact)->not->toBeNull()
        ->and($contact->source)->toBe(ContactSource::LaraTransfer)
        ->and($contact->name)->toBe('Bruno Exemplo')
        ->and($contact->city)->toBe('Santos')
        ->and($contact->uf)->toBe('SP')
        ->and($contact->laratransfer_client_id)->toBe(5)
        ->and($contact->laratransfer_transfers)->toBe(0)
        ->and($contact->email)->toBe('bruno@exemplo.com.br')
        ->and(ContactEmail::where('contact_id', $contact->id)->sole()->source)->toBe(ContactEmailSource::LaraTransfer)
        ->and($report->created)->toBe(1)
        ->and($report->marked)->toBe(0)
        ->and($report->emailsAdded)->toBe(1);
});

it('names a created contact with the formatted phone when the name is empty', function () {
    syncClients([ltRow(5, '+5511988029000', name: '  ')]);

    expect(Contact::findByPhone('+5511988029000')?->name)->toBe('+55 (11) 98802-9000');
});

it('uses the laratransfer state for a created contact only when the phone gives none', function () {
    syncClients([ltRow(5, '+14155550100', state: 'Bahia')]);

    expect(Contact::findByPhone('+14155550100')?->uf)->toBe('BA');
});

it('adds the email to a contact and makes it primary only when there is none', function () {
    $without = Contact::factory()->create(['phone' => '+5511988029000', 'email' => null]);
    $with = Contact::factory()->create(['phone' => '+5511988029001', 'email' => 'antigo@exemplo.com.br']);

    $report = syncClients([
        ltRow(1, '+5511988029000', email: 'novo@exemplo.com.br'),
        ltRow(2, '+5511988029001', email: 'outro@exemplo.com.br'),
    ]);

    expect($without->refresh()->email)->toBe('novo@exemplo.com.br')
        ->and(ContactEmail::where('contact_id', $without->id)->count())->toBe(1)
        ->and($with->refresh()->email)->toBe('antigo@exemplo.com.br')
        ->and(ContactEmail::where('contact_id', $with->id)->where('email', 'outro@exemplo.com.br')->sole()->source)->toBe(ContactEmailSource::LaraTransfer)
        ->and($report->emailsAdded)->toBe(2);
});

it('leaves a removed email removed', function () {
    $contact = Contact::factory()->create(['phone' => '+5511988029000', 'email' => null]);
    ContactEmail::factory()->removed()->create(['contact_id' => $contact->id, 'email' => 'ana@exemplo.com.br']);

    $report = syncClients([ltRow(1, '+5511988029000', email: 'ANA@exemplo.com.br')]);

    expect(ContactEmail::where('contact_id', $contact->id)->sole()->removed_at)->not->toBeNull()
        ->and($contact->refresh()->email)->toBeNull()
        ->and($report->emailsAdded)->toBe(0);
});

it('skips invalid and ignored emails', function () {
    $contact = Contact::factory()->create(['phone' => '+5511988029000', 'email' => null]);

    syncClients([ltRow(1, '+5511988029000', email: 'nao é email')]);
    syncClients([ltRow(1, '+5511988029000', email: 'reservas@seutransfer.com.br')]);
    syncClients([ltRow(1, '+5511988029000', email: 'noreply@loja.com.br')]);

    expect(ContactEmail::count())->toBe(0)
        ->and($contact->refresh()->email)->toBeNull();
});

it('does not write an email active on another contact and counts it', function () {
    $owner = Contact::factory()->create(['phone' => '+5511988029001', 'email' => 'ana@exemplo.com.br']);
    $contact = Contact::factory()->create(['phone' => '+5511988029000', 'email' => null]);

    $report = syncClients([ltRow(1, '+5511988029000', email: 'ana@exemplo.com.br')]);

    expect(ContactEmail::where('contact_id', $contact->id)->exists())->toBeFalse()
        ->and($contact->refresh()->email)->toBeNull()
        ->and($owner->refresh()->email)->toBe('ana@exemplo.com.br')
        ->and($report->emailsOnOtherContact)->toBe(1)
        ->and($report->emailsAdded)->toBe(0);
});

it('never creates an alert nor a note', function () {
    Contact::factory()->create(['phone' => '+5511988029001', 'email' => 'ana@exemplo.com.br']);
    Contact::factory()->create(['phone' => '+5511988029000', 'email' => null]);

    syncClients([
        ltRow(1, '+5511988029000', email: 'ana@exemplo.com.br'),
        ltRow(2, '+5511988029002', email: 'bia@gmial.com'),
    ]);

    expect(ContactEmail::whereNotNull('alert')->count())->toBe(0)
        ->and(Message::count())->toBe(0);
});

it('counts invalid phones and keeps the duplicate with most transfers, lowest id on a tie', function () {
    $report = syncClients([
        ltRow(1, null),
        ltRow(10, '+5511988029000', transfers: 2),
        ltRow(11, '+5511988029000', transfers: 5),
        ltRow(21, '+5511988029001', transfers: 1),
        ltRow(20, '+5511988029001', transfers: 1),
    ]);

    expect(Contact::findByPhone('+5511988029000')?->laratransfer_client_id)->toBe(11)
        ->and(Contact::findByPhone('+5511988029001')?->laratransfer_client_id)->toBe(20)
        ->and($report->read)->toBe(5)
        ->and($report->invalidPhone)->toBe(1)
        ->and($report->duplicatePhone)->toBe(2)
        ->and($report->created)->toBe(2);
});

it('keeps the mark and records the possible duplicate when the new phone is another contact\'s primary', function () {
    $old = Contact::factory()->create(['phone' => '+5511988029000']);
    $old->forceFill(['laratransfer_client_id' => 7, 'laratransfer_transfers' => 2, 'laratransfer_client_type' => LaraTransferClientType::PF, 'laratransfer_synced_at' => now()])->save();
    $new = Contact::factory()->create(['phone' => '+5511988029001']);

    $report = syncClients([ltRow(7, '+5511988029001', transfers: 3)]);

    $old->refresh();
    expect($new->refresh()->laratransfer_client_id)->toBeNull()
        ->and($old->laratransfer_client_id)->toBe(7)
        ->and($old->laratransfer_transfers)->toBe(3)
        ->and($old->phone)->toBe('+5511988029000')
        ->and($old->laratransfer_phone_conflict_contact_id)->toBe($new->id)
        ->and(ContactPhone::count())->toBe(0)
        ->and($report->marked)->toBe(1)
        ->and($report->possibleDuplicates)->toBe(1)
        ->and($report->created)->toBe(0);
});

it('keeps both marks and records the possible duplicate when two clients swap phones', function () {
    $a = Contact::factory()->create(['phone' => '+5511988029000']);
    $a->forceFill(['laratransfer_client_id' => 1, 'laratransfer_transfers' => 4])->save();
    $b = Contact::factory()->create(['phone' => '+5511988029001']);
    $b->forceFill(['laratransfer_client_id' => 2, 'laratransfer_transfers' => 4])->save();

    $report = syncClients([ltRow(2, '+5511988029000', transfers: 4), ltRow(1, '+5511988029001', transfers: 4)]);

    expect($a->refresh()->laratransfer_client_id)->toBe(1)
        ->and($a->phone)->toBe('+5511988029000')
        ->and($a->laratransfer_phone_conflict_contact_id)->toBe($b->id)
        ->and($b->refresh()->laratransfer_client_id)->toBe(2)
        ->and($b->phone)->toBe('+5511988029001')
        ->and($b->laratransfer_phone_conflict_contact_id)->toBe($a->id)
        ->and($report->possibleDuplicates)->toBe(2)
        ->and($report->marked)->toBe(2);
});

it('unmarks the contacts that are no longer clients, keeping contact and emails', function () {
    $gone = Contact::factory()->create(['phone' => '+5511988029000', 'email' => 'ana@exemplo.com.br']);
    $gone->forceFill(['laratransfer_client_id' => 3, 'laratransfer_transfers' => 1, 'laratransfer_client_type' => LaraTransferClientType::PF, 'laratransfer_synced_at' => now()])->save();
    $trashed = Contact::factory()->create(['phone' => '+5511988029002']);
    $trashed->forceFill(['laratransfer_client_id' => 4, 'laratransfer_transfers' => 1])->save();
    $trashed->delete();

    $report = syncClients([ltRow(5, '+5511988029001')]);

    $gone->refresh();
    expect($gone->laratransfer_client_id)->toBeNull()
        ->and($gone->laratransfer_transfers)->toBeNull()
        ->and($gone->laratransfer_client_type)->toBeNull()
        ->and($gone->laratransfer_synced_at)->toBeNull()
        ->and($gone->email)->toBe('ana@exemplo.com.br')
        ->and(ContactEmail::where('contact_id', $gone->id)->count())->toBe(1)
        ->and(Contact::withTrashed()->findOrFail($trashed->id)->laratransfer_client_id)->toBeNull()
        ->and($report->unmarked)->toBe(2);
});

it('reads every page before writing', function () {
    $report = syncClients([
        ltRow(1, '+5511988029000'),
        ltRow(2, '+5511988029001'),
        ltRow(3, '+5511988029002'),
    ], perPage: 2);

    expect($report->read)->toBe(3)
        ->and(Contact::client()->count())->toBe(3);
});

it('writes nothing when a page fails', function () {
    $marked = Contact::factory()->create(['phone' => '+5511988029009']);
    $marked->forceFill(['laratransfer_client_id' => 99, 'laratransfer_transfers' => 1])->save();
    $this->fake->failingOnPage(2);

    expect(fn () => syncClients([ltRow(1, '+5511988029000'), ltRow(2, '+5511988029001')], perPage: 1))
        ->toThrow(LaraTransferUnavailable::class);

    expect(Contact::count())->toBe(1)
        ->and($marked->refresh()->laratransfer_client_id)->toBe(99);
});

it('refuses an empty list while some contact is a client', function () {
    $marked = Contact::factory()->create(['phone' => '+5511988029009']);
    $marked->forceFill(['laratransfer_client_id' => 99, 'laratransfer_transfers' => 1])->save();

    expect(fn () => syncClients([]))->toThrow(LaraTransferUnavailable::class, 'LaraTransfer devolveu zero clientes; nada foi alterado.');

    expect($marked->refresh()->laratransfer_client_id)->toBe(99);
});

it('writes nothing when fewer than 90 percent of the reported clients arrive', function () {
    $marked = Contact::factory()->create(['phone' => '+5511988029009']);
    $marked->forceFill(['laratransfer_client_id' => 99, 'laratransfer_transfers' => 1])->save();
    $this->fake->withReportedTotal(10);

    expect(fn () => syncClients([ltRow(1, '+5511988029000'), ltRow(2, '+5511988029001')]))
        ->toThrow(LaraTransferUnavailable::class, 'LaraTransfer devolveu 2 de 10 clientes; nada foi alterado.');

    expect(Contact::count())->toBe(1)
        ->and($marked->refresh()->laratransfer_client_id)->toBe(99);
});

it('accepts an empty list when nobody is a client', function () {
    expect(syncClients([])->read)->toBe(0);
});

it('dry run writes nothing and reports the same numbers', function () {
    Contact::factory()->create(['phone' => '+5511988029001', 'email' => 'ana@exemplo.com.br']);
    $existing = Contact::factory()->create(['phone' => '+5511988029000', 'email' => null]);
    $gone = Contact::factory()->create(['phone' => '+5511988029005']);
    $gone->forceFill(['laratransfer_client_id' => 50, 'laratransfer_transfers' => 1])->save();
    $rows = [
        ltRow(1, '+5511988029000', email: 'bruno@exemplo.com.br'),
        ltRow(2, '+5511988029002', email: 'ana@exemplo.com.br'),
        ltRow(3, '+5511988029002', transfers: 0),
        ltRow(4, null),
        ltRow(5, '+5511988029003', email: 'cris@exemplo.com.br'),
    ];

    $dry = syncClients($rows, dryRun: true);

    expect(Contact::count())->toBe(3)
        ->and(ContactEmail::count())->toBe(1)
        ->and($existing->refresh()->laratransfer_client_id)->toBeNull()
        ->and($gone->refresh()->laratransfer_client_id)->toBe(50);

    $real = syncClients($rows);

    expect($dry->toArray())->toBe($real->toArray())
        ->and($real->toArray())->toBe([
            'read' => 5,
            'marked' => 1,
            'created' => 2,
            'emailsAdded' => 2,
            'emailsOnOtherContact' => 1,
            'invalidPhone' => 1,
            'duplicatePhone' => 1,
            'unmarked' => 1,
            'sameContact' => 0,
            'phoneDiffers' => 0,
            'phonesChanged' => 0,
            'phoneChangesWaiting' => 0,
            'possibleDuplicates' => 0,
        ]);
});

it('a contact created by the sync is found when the client writes on WhatsApp', function () {
    Queue::fake();
    Stage::factory()->handledByAi()->create(['position' => 0]);

    syncClients([ltRow(5, '+5511988029000', name: 'Bruno Exemplo')]);
    $created = Contact::findByPhone('+5511988029000');
    $count = Contact::count();

    $message = InboundWhatsappMessage::fromMeta(
        ['from' => '5511988029000', 'id' => 'wamid.sync-test', 'type' => 'text', 'text' => ['body' => 'Oi!']],
        [['wa_id' => '5511988029000', 'profile' => ['name' => 'Bruno']]],
    );
    $result = app(ReceiveWhatsappMessage::class)->handle($message);

    expect($created)->not->toBeNull()
        ->and(Contact::count())->toBe($count)
        ->and($result->conversation?->contact_id)->toBe($created?->id);
});

it('mantém a marca no contato unido enquanto o LaraTransfer está com o número antigo', function () {
    $united = clientContact(['phone' => '+5567991110000', 'laratransfer_client_id' => 7]);
    ContactPhone::factory()->for($united)->create(['phone' => '+5511988880000']);
    $stranger = Contact::factory()->create(['phone' => '+5511988880000']);

    $report = syncClients([ltRow(7, '+5511988880000')]);

    expect($united->fresh()->laratransfer_client_id)->toBe(7)
        ->and($united->fresh()->phone)->toBe('+5567991110000')
        ->and($stranger->fresh()->laratransfer_client_id)->toBeNull()
        ->and($report->created)->toBe(0)
        ->and($report->marked)->toBe(1)
        ->and($report->phoneDiffers)->toBe(1)
        ->and($report->possibleDuplicates)->toBe(0);
});

it('troca o número do contato quando o LaraTransfer trocou e ninguém tem o novo', function () {
    Queue::fake();
    $holder = clientContact(['phone' => '+5511988880000', 'laratransfer_client_id' => 7, 'wa_id' => '5511988880000']);
    Conversation::factory()->closed()->for($holder)->create();

    $report = syncClients([ltRow(7, '+5567991110000')]);

    $holder->refresh();
    $old = ContactPhone::where('contact_id', $holder->id)->sole();
    expect($holder->phone)->toBe('+5567991110000')
        ->and($holder->wa_id)->toBeNull()
        ->and($holder->inbound_cutoff_at?->toDateTimeString())->toBe('2026-11-27 05:30:00')
        ->and($holder->uf)->toBe('MS')
        ->and($holder->laratransfer_client_id)->toBe(7)
        ->and($old->phone)->toBe('+5511988880000')
        ->and($old->kind)->toBe(ContactPhoneKind::Previous)
        ->and($old->created_by_user_id)->toBeNull()
        ->and($holder->laratransfer_phone_pending_at)->toBeNull()
        ->and(Contact::count())->toBe(1)
        ->and(Message::count())->toBe(0)
        ->and($report->created)->toBe(0)
        ->and($report->phonesChanged)->toBe(1)
        ->and($report->marked)->toBe(1);
    Queue::assertNothingPushed();
});

it('removes the new number from the other numbers of another contact when changing the phone', function () {
    $holder = clientContact(['phone' => '+5511988880000', 'laratransfer_client_id' => 7]);
    $other = Contact::factory()->create(['phone' => '+5511988880001']);
    ContactPhone::factory()->for($other)->create(['phone' => '+5567991110000']);

    $report = syncClients([ltRow(7, '+5567991110000')]);

    expect($holder->fresh()->phone)->toBe('+5567991110000')
        ->and(ContactPhone::where('contact_id', $other->id)->exists())->toBeFalse()
        ->and($other->fresh()->laratransfer_client_id)->toBeNull()
        ->and($report->phonesChanged)->toBe(1);
});

it('waits for the open conversation to close and changes the phone in the next run', function () {
    $holder = clientContact(['phone' => '+5511988880000', 'laratransfer_client_id' => 7]);
    $conversation = Conversation::factory()->for($holder)->create();

    $first = syncClients([ltRow(7, '+5567991110000')]);

    expect($holder->fresh()->phone)->toBe('+5511988880000')
        ->and($holder->fresh()->laratransfer_client_id)->toBe(7)
        ->and(ContactPhone::count())->toBe(0)
        ->and($first->phoneChangesWaiting)->toBe(1)
        ->and($first->phonesChanged)->toBe(0)
        ->and($first->phoneDiffers)->toBe(0);

    $conversation->forceFill(['closed_at' => now()])->save();
    $second = syncClients([ltRow(7, '+5567991110000')]);

    expect($holder->fresh()->phone)->toBe('+5567991110000')
        ->and($second->phonesChanged)->toBe(1)
        ->and($second->phoneChangesWaiting)->toBe(0);
});

it('records a null conflict when the new number belongs to a trashed contact', function () {
    $holder = clientContact(['phone' => '+5511988880000', 'laratransfer_client_id' => 7]);
    $trashed = Contact::factory()->create(['phone' => '+5567991110000']);
    $trashed->delete();

    $report = syncClients([ltRow(7, '+5567991110000')]);

    $holder->refresh();
    expect($holder->laratransfer_client_id)->toBe(7)
        ->and($holder->phone)->toBe('+5511988880000')
        ->and($holder->laratransfer_phone_conflict_contact_id)->toBeNull()
        ->and(Contact::withTrashed()->findOrFail($trashed->id)->laratransfer_client_id)->toBeNull()
        ->and($report->possibleDuplicates)->toBe(1)
        ->and($report->phonesChanged)->toBe(0);
});

it('keeps the phone from here while the correction to LaraTransfer is pending', function () {
    $holder = clientContact([
        'phone' => '+5567991110000',
        'laratransfer_client_id' => 7,
        'laratransfer_phone_pending_at' => now()->subHour(),
        'laratransfer_phone_issue' => LaraTransferPhoneIssue::PhoneTaken,
    ]);

    $report = syncClients([ltRow(7, '+5511988880000')]);

    $holder->refresh();
    expect($holder->phone)->toBe('+5567991110000')
        ->and($holder->laratransfer_client_id)->toBe(7)
        ->and($holder->laratransfer_phone_pending_at)->not->toBeNull()
        ->and($holder->laratransfer_phone_issue)->toBe(LaraTransferPhoneIssue::PhoneTaken)
        ->and(Contact::count())->toBe(1)
        ->and($report->phoneDiffers)->toBe(1)
        ->and($report->phonesChanged)->toBe(0);
});

it('clears the pending correction and the conflict when the phone matches again', function () {
    $other = Contact::factory()->create(['phone' => '+5511988880001']);
    $holder = clientContact([
        'phone' => '+5567991110000',
        'laratransfer_client_id' => 7,
        'laratransfer_phone_pending_at' => now()->subHour(),
        'laratransfer_phone_issue' => LaraTransferPhoneIssue::PhoneTaken,
    ]);
    $holder->forceFill(['laratransfer_phone_conflict_contact_id' => $other->id])->save();

    $report = syncClients([ltRow(7, '+5567991110000')]);

    $holder->refresh();
    expect($holder->laratransfer_phone_pending_at)->toBeNull()
        ->and($holder->laratransfer_phone_issue)->toBeNull()
        ->and($holder->laratransfer_phone_conflict_contact_id)->toBeNull()
        ->and($report->phoneDiffers)->toBe(0)
        ->and($report->marked)->toBe(1);
});

it('keeps a note-not-saved pendency when the phone matches, clearing only the conflict', function () {
    $other = Contact::factory()->create(['phone' => '+5511988880001']);
    $holder = clientContact([
        'phone' => '+5567991110000',
        'laratransfer_client_id' => 7,
        'laratransfer_phone_pending_at' => now()->subHour(),
        'laratransfer_phone_issue' => LaraTransferPhoneIssue::NoteNotSaved,
    ]);
    $holder->forceFill(['laratransfer_phone_conflict_contact_id' => $other->id])->save();

    syncClients([ltRow(7, '+5567991110000')]);

    $holder->refresh();
    expect($holder->laratransfer_phone_pending_at)->not->toBeNull()
        ->and($holder->laratransfer_phone_issue)->toBe(LaraTransferPhoneIssue::NoteNotSaved)
        ->and($holder->laratransfer_phone_conflict_contact_id)->toBeNull();
});

it('clears an earlier conflict when the phone change finally happens', function () {
    $holder = clientContact(['phone' => '+5511988880000', 'laratransfer_client_id' => 7]);
    $gone = Contact::factory()->create(['phone' => '+5511988880001']);
    $holder->forceFill(['laratransfer_phone_conflict_contact_id' => $gone->id])->save();

    syncClients([ltRow(7, '+5567991110000')]);

    expect($holder->fresh()->phone)->toBe('+5567991110000')
        ->and($holder->fresh()->laratransfer_phone_conflict_contact_id)->toBeNull();
});

it('marks the contact that has the phone among its other numbers when nobody holds the client', function () {
    $contact = Contact::factory()->create(['phone' => '+5567991110000']);
    ContactPhone::factory()->for($contact)->create(['phone' => '+5511988880000']);

    $report = syncClients([ltRow(9, '+5511988880000')]);

    expect($contact->fresh()->laratransfer_client_id)->toBe(9)
        ->and($contact->fresh()->phone)->toBe('+5567991110000')
        ->and(Contact::count())->toBe(1)
        ->and($report->marked)->toBe(1)
        ->and($report->created)->toBe(0);
});

it('rule 1 wins: a second client on the same contact counts as same contact', function () {
    $united = clientContact(['phone' => '+5567991110000', 'laratransfer_client_id' => 7]);
    ContactPhone::factory()->for($united)->create(['phone' => '+5511988880000']);

    $report = syncClients([ltRow(8, '+5567991110000'), ltRow(7, '+5511988880000')]);

    expect($united->fresh()->laratransfer_client_id)->toBe(7)
        ->and(Contact::client()->count())->toBe(1)
        ->and(Contact::count())->toBe(1)
        ->and($report->sameContact)->toBe(1)
        ->and($report->phoneDiffers)->toBe(1)
        ->and($report->marked)->toBe(1)
        ->and($report->created)->toBe(0);
});

it('follows the old behaviour when the holder is in the trash', function () {
    $trashed = clientContact(['phone' => '+5511988880000', 'laratransfer_client_id' => 7]);
    $trashed->delete();

    $report = syncClients([ltRow(7, '+5567991110000')]);

    $created = Contact::findByPhone('+5567991110000');
    expect($created?->laratransfer_client_id)->toBe(7)
        ->and(Contact::withTrashed()->findOrFail($trashed->id)->laratransfer_client_id)->toBeNull()
        ->and(Contact::withTrashed()->findOrFail($trashed->id)->phone)->toBe('+5511988880000')
        ->and(ContactPhone::count())->toBe(0)
        ->and($report->created)->toBe(1)
        ->and($report->phonesChanged)->toBe(0);
});

it('clears the pending correction and the conflict of a contact that loses the mark', function () {
    $other = Contact::factory()->create(['phone' => '+5511988880001']);
    $gone = clientContact([
        'phone' => '+5511988880000',
        'laratransfer_client_id' => 7,
        'laratransfer_phone_pending_at' => now()->subHour(),
        'laratransfer_phone_issue' => LaraTransferPhoneIssue::Unavailable,
    ]);
    $gone->forceFill(['laratransfer_phone_conflict_contact_id' => $other->id])->save();

    $report = syncClients([ltRow(9, '+5567991110000')]);

    $gone->refresh();
    expect($gone->laratransfer_client_id)->toBeNull()
        ->and($gone->laratransfer_phone_pending_at)->toBeNull()
        ->and($gone->laratransfer_phone_issue)->toBeNull()
        ->and($gone->laratransfer_phone_conflict_contact_id)->toBeNull()
        ->and($gone->hasLaraTransferPhonePending())->toBeFalse()
        ->and($report->unmarked)->toBe(1);
});

it('dry run of the phone rules reports the same numbers and leaves no phone changed', function () {
    $changing = clientContact(['phone' => '+5511988880000', 'laratransfer_client_id' => 7]);
    $waiting = Contact::factory()->create(['phone' => '+5511988880002']);
    $waiting->forceFill(['laratransfer_client_id' => 8])->save();
    Conversation::factory()->for($waiting)->create();
    $duplicate = Contact::factory()->create(['phone' => '+5511988880003']);
    $duplicate->forceFill(['laratransfer_client_id' => 10])->save();
    Contact::factory()->create(['phone' => '+5511988880004']);
    $united = Contact::factory()->create(['phone' => '+5511988880005']);
    $united->forceFill(['laratransfer_client_id' => 11])->save();
    ContactPhone::factory()->for($united)->create(['phone' => '+5511988880006']);
    $rows = [
        ltRow(7, '+5567991110000'),
        ltRow(8, '+5567991110001'),
        ltRow(10, '+5511988880004'),
        ltRow(11, '+5511988880006'),
        ltRow(12, '+5511988880005'),
    ];

    $dry = syncClients($rows, dryRun: true);

    expect(ContactPhone::count())->toBe(1)
        ->and($changing->fresh()->phone)->toBe('+5511988880000')
        ->and($duplicate->fresh()->laratransfer_phone_conflict_contact_id)->toBeNull();

    $real = syncClients($rows);

    expect($dry->toArray())->toBe($real->toArray())
        ->and($real->phonesChanged)->toBe(1)
        ->and($real->phoneChangesWaiting)->toBe(1)
        ->and($real->possibleDuplicates)->toBe(1)
        ->and($real->phoneDiffers)->toBe(1)
        ->and($real->sameContact)->toBe(1)
        ->and($changing->fresh()->phone)->toBe('+5567991110000');
});
