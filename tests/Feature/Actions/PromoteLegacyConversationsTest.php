<?php

use App\Actions\Legacy\ImportJetSalesLegacy;
use App\Actions\Legacy\PromoteLegacyConversations;
use App\Events\ConversationChanged;
use App\Events\ConversationHandedOff;
use App\Events\MessageReceived;
use App\Events\StagesChanged;
use App\Filament\Pages\Atendimento;
use App\Livewire\Chat\ConversationThread;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use App\Support\PendingCounter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Support\JetSalesBackup;

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-11-20 12:00:00');
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->atendimento = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    $this->ingrid = User::factory()->create(['name' => 'Ingrid da Seu Transfer']);
    $this->ticket = fn (array $attributes = [], ?Contact $contact = null): Conversation => Conversation::factory()->legacy()
        ->for($contact ?? Contact::factory())
        ->for($this->atendimento)
        ->create(['jetsales_status' => 'open', 'assigned_user_id' => $this->ingrid->id, 'opened_at' => '2026-11-01 10:00:00', 'closed_at' => '2026-11-10 10:00:00', ...$attributes]);
    $this->message = fn (Conversation $conversation, string $type, string $at, string $body = 'texto'): Message => Message::factory()
        ->for($conversation)->create(['type' => $type, 'body' => $body, 'created_at' => $at]);
    $this->promote = fn (bool $dryRun = false) => app(PromoteLegacyConversations::class)->handle($dryRun);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('marks a promoted conversation as waiting when the client wrote last', function () {
    $waiting = ($this->ticket)(['jetsales_ticket_id' => 700101]);
    ($this->message)($waiting, 'outbound', '2026-11-19 09:00:00');
    ($this->message)($waiting, 'inbound', '2026-11-19 10:00:00');
    $answered = ($this->ticket)(['jetsales_ticket_id' => 700102]);
    ($this->message)($answered, 'inbound', '2026-11-19 09:00:00');
    ($this->message)($answered, 'outbound', '2026-11-19 10:00:00');

    ($this->promote)();

    expect(Conversation::query()->findOrFail($waiting->id)->awaiting_reply_since?->toDateTimeString())->toBe('2026-11-19 10:00:00')
        ->and(Conversation::query()->findOrFail($answered->id)->awaiting_reply_since)->toBeNull();
});

it('brings an open JetSales ticket to the board, in its stage and with its owner', function () {
    Conversation::factory()->for($this->atendimento)->create(['position' => 4]);
    $legacy = ($this->ticket)(['jetsales_ticket_id' => 700001, 'jetsales_data' => ['id' => '700001']]);
    ($this->message)($legacy, 'inbound', '2026-11-09 09:00:00', 'Quero um transfer');
    ($this->message)($legacy, 'outbound', '2026-11-09 09:10:00', 'Claro!');

    $report = ($this->promote)();

    $conversation = Conversation::query()->findOrFail($legacy->id);

    expect($conversation->is_legacy)->toBeFalse()
        ->and($conversation->isOpen())->toBeTrue()
        ->and($conversation->stage_id)->toBe($this->atendimento->id)
        ->and($conversation->assigned_user_id)->toBe($this->ingrid->id)
        ->and($conversation->position)->toBe(5)
        ->and($conversation->unread_count)->toBe(0)
        ->and($conversation->last_inbound_at?->toDateTimeString())->toBe('2026-11-09 09:00:00')
        ->and($conversation->whatsappWindowOpen())->toBeFalse()
        ->and($conversation->whatsapp_number_id)->toBeNull()
        ->and($conversation->opened_at->toDateTimeString())->toBe('2026-11-01 10:00:00')
        ->and($conversation->jetsales_ticket_id)->toBe(700001)
        ->and($conversation->jetsales_status)->toBe('open')
        ->and($conversation->messages()->where('type', 'event')->pluck('body')->all())->toBe(['Atendimento trazido do JetSales'])
        ->and(Conversation::legacyOnly()->count())->toBe(0)
        ->and($report->candidates)->toBe(1)
        ->and($report->promoted)->toBe(1)
        ->and($report->byStage)->toBe(['ATENDIMENTO' => 1])
        ->and($report->byAssignee)->toBe(['Ingrid da Seu Transfer' => 1])
        ->and($report->awaitingReply)->toBe(0)
        ->and($report->outsideWindow)->toBe(1)
        ->and($report->kept)->toBe([]);
});

it('promotes pending tickets too and leaves the closed ones in the legacy', function () {
    $pending = ($this->ticket)(['jetsales_status' => 'pending']);
    $closed = ($this->ticket)(['jetsales_status' => 'closed']);

    ($this->promote)();

    expect(Conversation::query()->whereKey($pending->id)->exists())->toBeTrue()
        ->and(Conversation::legacyOnly()->pluck('id')->all())->toBe([$closed->id]);
});

it('shows the promoted conversation on the board and in the Chat, with its old messages', function () {
    $me = loginAsAttendant();
    $legacy = ($this->ticket)(['assigned_user_id' => $me->id], Contact::factory()->create(['name' => 'Cliente do JetSales']));
    ($this->message)($legacy, 'inbound', '2026-11-09 09:00:00', 'Mensagem antiga do JetSales');

    ($this->promote)();

    Livewire::test(Atendimento::class)->assertSee('Cliente do JetSales');
    Livewire::test(ConversationThread::class, ['conversationId' => $legacy->id])
        ->assertSee('Mensagem antiga do JetSales')
        ->assertSee('Atendimento trazido do JetSales');
});

it('enters a ticket of the ai stage without an owner', function () {
    $legacy = ($this->ticket)(['stage_id' => $this->sdr->id]);

    $report = ($this->promote)();

    expect(Conversation::query()->findOrFail($legacy->id)->assigned_user_id)->toBeNull()
        ->and($report->byAssignee)->toBe(['Sem responsável' => 1])
        ->and($report->byStage)->toBe(['SDR' => 1]);
});

it('marks as unread the tickets whose client is waiting for a reply', function () {
    $waiting = ($this->ticket)();
    ($this->message)($waiting, 'inbound', '2026-11-09 09:00:00');
    ($this->message)($waiting, 'outbound', '2026-11-09 09:10:00');
    ($this->message)($waiting, 'inbound', '2026-11-09 09:20:00');
    ($this->message)($waiting, 'inbound', '2026-11-09 09:21:00');
    $answered = ($this->ticket)();
    ($this->message)($answered, 'inbound', '2026-11-09 09:00:00');
    ($this->message)($answered, 'outbound', '2026-11-09 09:10:00');
    $onlyClient = ($this->ticket)(['assigned_user_id' => null]);
    ($this->message)($onlyClient, 'inbound', '2026-11-09 09:00:00');
    $empty = ($this->ticket)();

    $report = ($this->promote)();

    expect(Conversation::query()->findOrFail($waiting->id)->unread_count)->toBe(2)
        ->and(Conversation::query()->findOrFail($answered->id)->unread_count)->toBe(0)
        ->and(Conversation::query()->findOrFail($onlyClient->id)->unread_count)->toBe(1)
        ->and(Conversation::query()->findOrFail($empty->id)->unread_count)->toBe(0)
        ->and(Conversation::query()->findOrFail($empty->id)->last_inbound_at)->toBeNull()
        ->and($report->awaitingReply)->toBe(2)
        ->and(PendingCounter::count(User::factory()->create()))->toBe(1);
});

it('keeps the 24h window open when the client wrote less than a day before', function () {
    $recent = ($this->ticket)();
    ($this->message)($recent, 'inbound', '2026-11-20 08:00:00');

    $report = ($this->promote)();

    expect(Conversation::query()->findOrFail($recent->id)->whatsappWindowOpen())->toBeTrue()
        ->and($report->outsideWindow)->toBe(0);
});

it('leaves in the legacy the ticket of a contact that already has an open conversation', function () {
    $contact = Contact::factory()->create();
    $live = Conversation::factory()->for($contact)->for($this->sdr)->create();
    $legacy = ($this->ticket)([], $contact);

    $report = ($this->promote)();

    expect(Conversation::legacyOnly()->whereKey($legacy->id)->exists())->toBeTrue()
        ->and(Conversation::query()->open()->where('contact_id', $contact->id)->pluck('id')->all())->toBe([$live->id])
        ->and($report->promoted)->toBe(0)
        ->and($report->kept)->toBe(['has_open_conversation' => 1]);
});

it('leaves in the legacy the ticket of a contact in the trash', function () {
    $contact = Contact::factory()->create();
    $legacy = ($this->ticket)([], $contact);
    $contact->delete();

    $report = ($this->promote)();

    expect(Conversation::legacyOnly()->whereKey($legacy->id)->exists())->toBeTrue()
        ->and($report->kept)->toBe(['contact_trashed' => 1]);
});

it('brings only the most recent open ticket of a contact', function () {
    $contact = Contact::factory()->create();
    $older = ($this->ticket)(['opened_at' => '2026-10-01 10:00:00'], $contact);
    $newer = ($this->ticket)(['opened_at' => '2026-11-05 10:00:00'], $contact);

    $report = ($this->promote)();

    expect(Conversation::query()->open()->where('contact_id', $contact->id)->pluck('id')->all())->toBe([$newer->id])
        ->and(Conversation::legacyOnly()->pluck('id')->all())->toBe([$older->id])
        ->and($report->promoted)->toBe(1)
        ->and($report->kept)->toBe(['older_ticket' => 1]);
});

it('brings a ticket of an inactive stage and says so', function () {
    $inactive = Stage::factory()->inactive()->create(['name' => 'ANTIGA']);
    $legacy = ($this->ticket)(['stage_id' => $inactive->id]);

    $report = ($this->promote)();

    expect(Conversation::query()->findOrFail($legacy->id)->isOpen())->toBeTrue()
        ->and($report->inactiveStage)->toBe(1);
});

it('changes nothing in a dry run and reports the same numbers', function () {
    $contact = Contact::factory()->create();
    ($this->ticket)(['opened_at' => '2026-10-01 10:00:00'], $contact);
    $waiting = ($this->ticket)(['opened_at' => '2026-11-05 10:00:00'], $contact);
    ($this->message)($waiting, 'inbound', '2026-11-09 09:00:00');
    ($this->ticket)(['stage_id' => $this->sdr->id]);

    $busy = Contact::factory()->create();
    Conversation::factory()->for($busy)->for($this->sdr)->create();
    ($this->ticket)([], $busy);
    $trashed = Contact::factory()->create();
    ($this->ticket)([], $trashed);
    $trashed->delete();

    $dry = ($this->promote)(dryRun: true);

    expect(Conversation::legacyOnly()->count())->toBe(5)
        ->and(Conversation::legacyOnly()->whereNotNull('legacy_kept_reason')->count())->toBe(0)
        ->and(Message::query()->where('type', 'event')->count())->toBe(0);

    $real = ($this->promote)();

    expect((array) $dry)->toBe((array) $real)
        ->and($real->promoted)->toBe(2);
});

it('never brings later a ticket it once left in the legacy for good', function () {
    $contact = Contact::factory()->create();
    $live = Conversation::factory()->for($contact)->for($this->sdr)->create();
    $legacy = ($this->ticket)([], $contact);
    $older = ($this->ticket)(['opened_at' => '2026-10-01 10:00:00'], $twice = Contact::factory()->create());
    $newer = ($this->ticket)(['opened_at' => '2026-11-05 10:00:00'], $twice);

    ($this->promote)();
    $live->update(['closed_at' => now()]);
    Conversation::query()->whereKey($newer->id)->update(['closed_at' => now()]);

    $again = ($this->promote)();

    expect($again->candidates)->toBe(0)
        ->and($again->promoted)->toBe(0)
        ->and(Conversation::legacyOnly()->pluck('id')->sort()->values()->all())->toBe([$legacy->id, $older->id])
        ->and(Conversation::legacyOnly()->findOrFail($legacy->id)->legacy_kept_reason)->toBe('has_open_conversation')
        ->and(Conversation::legacyOnly()->findOrFail($older->id)->legacy_kept_reason)->toBe('older_ticket');
});

it('tries again later the ticket of a contact that was in the trash', function () {
    $contact = Contact::factory()->create();
    $legacy = ($this->ticket)([], $contact);
    $contact->delete();
    ($this->promote)();
    $contact->restore();

    expect(($this->promote)()->promoted)->toBe(1)
        ->and(Conversation::query()->whereKey($legacy->id)->exists())->toBeTrue();
});

it('lines the promoted conversations up at the end of the stage, each in its own position', function () {
    Conversation::factory()->for($this->atendimento)->create(['position' => 0]);
    Conversation::factory()->for($this->atendimento)->create(['position' => 1]);
    $older = ($this->ticket)(['opened_at' => '2026-10-01 10:00:00']);
    $newer = ($this->ticket)(['opened_at' => '2026-11-05 10:00:00']);
    $inEmptyStage = ($this->ticket)(['stage_id' => Stage::factory()->create(['name' => 'LOGISTICA'])->id]);

    ($this->promote)();

    expect(Conversation::query()->findOrFail($newer->id)->position)->toBe(2)
        ->and(Conversation::query()->findOrFail($older->id)->position)->toBe(3)
        ->and(Conversation::query()->findOrFail($inEmptyStage->id)->position)->toBe(0)
        ->and(Conversation::query()->open()->where('stage_id', $this->atendimento->id)->pluck('position')->sort()->values()->all())->toBe([0, 1, 2, 3]);
});

it('promotes nothing on a second run', function () {
    ($this->ticket)();
    ($this->promote)();

    $again = ($this->promote)();

    expect($again->candidates)->toBe(0)
        ->and($again->promoted)->toBe(0)
        ->and(Message::query()->where('body', 'Atendimento trazido do JetSales')->count())->toBe(1);
});

it('tells the screens once and never alerts the team', function () {
    ($this->ticket)();
    ($this->ticket)();
    Event::fake([ConversationChanged::class, StagesChanged::class, MessageReceived::class, ConversationHandedOff::class]);

    ($this->promote)();

    Event::assertDispatchedTimes(StagesChanged::class, 1);
    // One conversation notice too: it is what the Chat lists and the counters listen to.
    Event::assertDispatchedTimes(ConversationChanged::class, 1);
    Event::assertNotDispatched(MessageReceived::class);
    Event::assertNotDispatched(ConversationHandedOff::class);
});

it('is left alone by a new import after it reached the board', function () {
    foreach (['SDR', 'ATENDIMENTO', 'FOLLOW UP', 'LOGISTICA', 'Legado Analisar'] as $name) {
        Stage::query()->firstOrCreate(['name' => $name], ['color' => '#111111', 'position' => 9, 'is_active' => true, 'handled_by_ai' => false]);
    }
    foreach (['ingrid', 'aliah', 'felipe', 'mecenas'] as $local) {
        User::factory()->create(['email' => "{$local}@seutransfer.com.br"]);
    }
    Contact::factory()->create(['jetsales_id' => 500001, 'jetsales_data' => [['id' => '500001']]]);
    $backup = fn (string $status, string $closedAt) => JetSalesBackup::write(
        [JetSalesBackup::ticket(['status' => $status, 'closedAt' => $closedAt])],
        [JetSalesBackup::message(['id' => '00000000-0000-4000-8000-000000000001'])],
    );

    app(ImportJetSalesLegacy::class)->handle($backup('open', ''));
    app(PromoteLegacyConversations::class)->handle(recentDays: 0);
    $report = app(ImportJetSalesLegacy::class)->handle($backup('closed', '2026-11-19T10:00:00.000Z'));

    $conversation = Conversation::query()->where('jetsales_ticket_id', 700001)->firstOrFail();

    expect($conversation->isOpen())->toBeTrue()
        ->and($conversation->jetsales_status)->toBe('open')
        ->and($report->ticketsOnBoard)->toBe(1)
        ->and($report->messagesSkipped)->toBe(['ticket_on_board' => 1]);
});

it('brings only the tickets with a message in the last fifteen days', function () {
    $recent = ($this->ticket)(['last_message_at' => '2026-11-06 12:00:00']);
    $old = ($this->ticket)(['last_message_at' => '2026-11-05 11:59:00']);
    $silent = ($this->ticket)(['last_message_at' => null, 'closed_at' => '2026-10-01 10:00:00']);

    $report = ($this->promote)();

    expect(Conversation::query()->open()->pluck('id')->all())->toBe([$recent->id])
        ->and(Conversation::legacyOnly()->pluck('id')->sort()->values()->all())->toBe([$old->id, $silent->id])
        ->and(Conversation::legacyOnly()->whereNotNull('legacy_kept_reason')->count())->toBe(0)
        ->and($report->candidates)->toBe(3)
        ->and($report->promoted)->toBe(1)
        ->and($report->kept)->toBe(['inactive' => 2])
        ->and($report->recentDays)->toBe(15);
});

it('brings every ticket of the logistics stage, whatever its age', function () {
    $logistics = Stage::factory()->create(['name' => 'Logistica']);
    $oldLogistics = ($this->ticket)(['stage_id' => $logistics->id, 'last_message_at' => '2026-03-01 10:00:00']);
    $oldService = ($this->ticket)(['last_message_at' => '2026-03-01 10:00:00']);

    $report = ($this->promote)();

    expect(Conversation::query()->open()->pluck('id')->all())->toBe([$oldLogistics->id])
        ->and(Conversation::legacyOnly()->pluck('id')->all())->toBe([$oldService->id])
        ->and($report->byStage)->toBe(['Logistica' => 1])
        ->and($report->kept)->toBe(['inactive' => 1]);
});

it('takes another number of days, and zero brings them all', function () {
    $old = ($this->ticket)(['last_message_at' => '2026-10-25 10:00:00']);
    $older = ($this->ticket)(['last_message_at' => '2026-06-01 10:00:00']);

    expect(app(PromoteLegacyConversations::class)->handle(dryRun: true, recentDays: 30)->promoted)->toBe(1)
        ->and(app(PromoteLegacyConversations::class)->handle(dryRun: true, recentDays: 0)->promoted)->toBe(2)
        ->and(app(PromoteLegacyConversations::class)->handle(dryRun: true)->promoted)->toBe(0);

    app(PromoteLegacyConversations::class)->handle(recentDays: 30);

    expect(Conversation::query()->open()->pluck('id')->all())->toBe([$old->id])
        ->and(Conversation::legacyOnly()->pluck('id')->all())->toBe([$older->id]);
});

it('still brings later a ticket left out for being inactive, when asked with more days', function () {
    $old = ($this->ticket)(['last_message_at' => '2026-10-25 10:00:00']);
    ($this->promote)();

    expect(app(PromoteLegacyConversations::class)->handle(recentDays: 60)->promoted)->toBe(1)
        ->and(Conversation::query()->whereKey($old->id)->exists())->toBeTrue();
});
