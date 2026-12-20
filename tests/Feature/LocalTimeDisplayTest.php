<?php

use App\Actions\Atendimento\SuggestConversationSummary;
use App\Enums\MessageType;
use App\Filament\Resources\Contacts\Pages\ListContacts;
use App\Filament\Resources\Contacts\Widgets\ContactStats;
use App\Filament\Resources\Conversations\Pages\ListConversations;
use App\Filament\Resources\Simulations\Pages\ListSimulations;
use App\Livewire\Chat\ConversationThread;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Simulation;
use Carbon\CarbonImmutable;
use Filament\Support\Facades\FilamentTimezone;
use Livewire\Livewire;

/*
 | The database keeps UTC; everything a person reads is São Paulo time.
 | 2026-11-10 02:53 UTC is 23:53 of the 9th in São Paulo: a different hour and a different day.
 */

beforeEach(function () {
    $this->me = loginAsAdministrator();
    $this->late = CarbonImmutable::parse('2026-11-10 02:53:00', 'UTC');
});

it('makes Filament tables, entries and pickers use the display timezone', function () {
    expect(FilamentTimezone::get())->toBe('America/Sao_Paulo');

    useDisplayTimezone('America/Manaus');

    expect(FilamentTimezone::get())->toBe('America/Manaus');

    tenancy()->end();

    expect(FilamentTimezone::get())->toBe('America/Sao_Paulo');
});

it('shows table dates in the timezone the company chose', function () {
    useDisplayTimezone('America/Manaus');
    $conversation = Conversation::factory()->create(['last_message_at' => $this->late]);

    expect($conversation->formattedLastActivity())->toBe('09/11/2026');

    Livewire::test(ListConversations::class)
        ->assertTableColumnFormattedStateSet('last_message_at', '09/11/2026 22:53', $conversation);
});

it('shows the last activity of a card in local time, as an hour while it is still the local day', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-10 02:59:00', 'UTC'));
    $conversation = Conversation::factory()->create(['last_message_at' => $this->late]);

    expect($conversation->formattedLastActivity())->toBe('23:53');
});

it('shows the last activity as a local date once the local day is over', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-10 12:00:00', 'UTC'));
    $conversation = Conversation::factory()->create(['last_message_at' => $this->late]);

    expect($conversation->formattedLastActivity())->toBe('09/11/2026');
});

it('shows message times, the day chips and the opening line of the chat in local time', function () {
    $contact = Contact::factory()->create();
    Conversation::factory()->for($contact)->closed()->create(['opened_at' => $this->late->subDays(5), 'closed_at' => $this->late->subDays(4)]);
    $conversation = Conversation::factory()->for($contact)->assignedTo($this->me)->create(['opened_at' => $this->late]);
    $message = Message::factory()->for($conversation)->create(['type' => MessageType::Inbound, 'body' => 'Boa noite']);
    $message->forceFill(['created_at' => $this->late])->saveQuietly();

    Livewire::test(ConversationThread::class, ['conversationId' => $conversation->id])
        ->assertSeeInOrder(['aberta em 09/11/2026', '23:53', '09/11/2026', 'Boa noite', '23:53'])
        ->assertDontSee('02:53')
        ->assertDontSee('10/11/2026');
});

it('shows when a previous conversation ran in local time', function () {
    $contact = Contact::factory()->create();
    Conversation::factory()->for($contact)->closed()->create(['opened_at' => $this->late->subDay(), 'closed_at' => $this->late]);
    $conversation = Conversation::factory()->for($contact)->assignedTo($this->me)->create(['opened_at' => $this->late->addHour()]);

    Livewire::test(ConversationThread::class, ['conversationId' => $conversation->id])
        ->call('toggleHistory')
        ->assertSee('08/11/2026 23:53 → 09/11/2026 23:53');
});

it('shows when a conversation was closed in local time', function () {
    $conversation = Conversation::factory()->closed()->create(['closed_at' => $this->late]);

    $component = Livewire::test(ConversationThread::class, ['conversationId' => $conversation->id]);

    expect($component->instance()->closureLine)->toEndWith('09/11 23:53');
});

it('gives the summary writer the local time of each message', function () {
    $conversation = Conversation::factory()->create();
    $message = Message::factory()->for($conversation)->create(['type' => MessageType::Inbound, 'body' => 'Boa noite']);
    $message->forceFill(['created_at' => $this->late])->saveQuietly();

    $line = (new ReflectionMethod(SuggestConversationSummary::class, 'line'))
        ->invoke(app(SuggestConversationSummary::class), $message->refresh());

    expect($line)->toStartWith('[09/11/2026 23:53]');
});

it('shows table dates in local time', function () {
    $conversation = Conversation::factory()->create(['last_message_at' => $this->late]);
    $contact = Contact::factory()->create();
    $contact->forceFill(['created_at' => $this->late])->saveQuietly();

    Livewire::test(ListConversations::class)
        ->assertTableColumnFormattedStateSet('last_message_at', '09/11/2026 23:53', $conversation);

    Livewire::test(ListContacts::class)
        ->assertTableColumnFormattedStateSet('created_at', '09/11/2026', $contact);
});

it('filters contacts by the local day they were created', function () {
    $night = Contact::factory()->create();
    $night->forceFill(['created_at' => $this->late])->saveQuietly();            // 09/11 23:53 local
    $morning = Contact::factory()->create();
    $morning->forceFill(['created_at' => '2026-11-10 13:00:00'])->saveQuietly(); // 10/11 10:00 local

    Livewire::test(ListContacts::class)
        ->filterTable('created_at', ['created_from' => '2026-11-10', 'created_until' => '2026-11-10'])
        ->assertCanSeeTableRecords([$morning])
        ->assertCanNotSeeTableRecords([$night])
        ->removeTableFilters()
        ->filterTable('created_at', ['created_from' => '2026-11-09', 'created_until' => '2026-11-09'])
        ->assertCanSeeTableRecords([$night])
        ->assertCanNotSeeTableRecords([$morning]);
});

it('filters simulations by the local day they were created', function () {
    $night = Simulation::factory()->create();
    $night->forceFill(['created_at' => $this->late])->saveQuietly();

    Livewire::test(ListSimulations::class)
        ->filterTable('period', ['from' => '2026-11-09', 'until' => '2026-11-09'])
        ->assertCanSeeTableRecords([$night])
        ->removeTableFilters()
        ->filterTable('period', ['from' => '2026-11-10', 'until' => '2026-11-10'])
        ->assertCanNotSeeTableRecords([$night]);
});

it('counts "this month" by the local calendar', function () {
    // 01/11 01:00 UTC is still 31/10 22:00 in São Paulo: the month on screen is October.
    $this->travelTo(CarbonImmutable::parse('2026-11-01 01:00:00', 'UTC'));

    foreach (['2026-10-10 12:00:00', '2026-11-01 00:30:00'] as $index => $createdAt) {
        $contact = Contact::factory()->create(['phone' => '+551198765000'.$index]);
        $contact->forceFill(['created_at' => $createdAt])->saveQuietly();
    }

    Livewire::test(ContactStats::class)->assertSeeInOrder(['Neste mês', '2', 'Neste ano', '2']);
});
