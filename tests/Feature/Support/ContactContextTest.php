<?php

use App\Enums\SimulationMode;
use App\Models\Contact;
use App\Models\ContactPhone;
use App\Models\Conversation;
use App\Models\Simulation;
use App\Services\LaraTransfer\ClientLookup;
use App\Services\LaraTransfer\LaraTransferClient;
use App\Services\LaraTransfer\UnconfiguredLaraTransferClient;
use App\Support\ContactContext;
use Carbon\CarbonImmutable;
use Tests\Support\FakeLaraTransferClient;

beforeEach(function () {
    $this->contact = Contact::factory()->create(['name' => 'Mariana Exemplo', 'phone' => '+5511999990000']);
    $this->fake = new FakeLaraTransferClient;
    $this->app->instance(LaraTransferClient::class, $this->fake);
});

/**
 * @param  list<array<string, mixed>>  $transfers
 */
function contactContextLookup(int $transfersCount, array $transfers = []): ClientLookup
{
    return new ClientLookup(name: 'Mariana Exemplo', since: '2025-03-10', transfersCount: $transfersCount, transfers: $transfers);
}

it('marks a contact with transfers as a client and stores the lookup', function () {
    CarbonImmutable::setTestNow('2026-10-19 10:00:00');
    $transfers = [['date' => '2026-09-01', 'origin' => 'Aeroporto Fictício', 'destination' => 'Hotel Fictício', 'situation' => 'done']];
    $this->fake->withClient('+5511999990000', contactContextLookup(4, $transfers));
    $conversation = Conversation::factory()->for($this->contact)->create();

    $context = app(ContactContext::class)->capture($conversation);

    expect($context)->toBe([
        'kind' => 'client',
        'lookup' => 'ok',
        'previous_conversations' => 0,
        'client' => ['name' => 'Mariana Exemplo', 'since' => '2025-03-10', 'transfers_count' => 4, 'transfers' => $transfers],
        'fetched_at' => CarbonImmutable::now()->toIso8601String(),
    ])
        ->and($conversation->refresh()->contact_context)->toBe($context)
        ->and($this->fake->calls())->toBe(1);
});

it('marks a registered contact with only cancelled transfers and a previous conversation as returning', function () {
    $this->fake->withClient('+5511999990000', contactContextLookup(0, [['date' => '2026-08-01', 'situation' => 'cancelled']]));
    Conversation::factory()->for($this->contact)->closed()->openedAt(now()->subDays(30))->create();
    $conversation = Conversation::factory()->for($this->contact)->create();

    $context = app(ContactContext::class)->capture($conversation);

    expect($context['kind'])->toBe('returning')
        ->and($context['lookup'])->toBe('ok')
        ->and($context['previous_conversations'])->toBe(1)
        ->and($context['client']['transfers_count'] ?? null)->toBe(0)
        ->and($context['client']['transfers'][0]['situation'] ?? null)->toBe('cancelled');
});

it('marks an unknown contact without previous conversations as new', function () {
    $conversation = Conversation::factory()->for($this->contact)->create();

    $context = app(ContactContext::class)->capture($conversation);

    expect($context)->toMatchArray(['kind' => 'new', 'lookup' => 'ok', 'previous_conversations' => 0, 'client' => null])
        ->and(ContactContext::isUnavailable($conversation))->toBeFalse();
});

it('records an unavailable lookup without throwing when the laratransfer fails', function () {
    $this->fake->failing();
    Conversation::factory()->for($this->contact)->closed()->openedAt(now()->subDays(30))->create();
    $conversation = Conversation::factory()->for($this->contact)->create();

    $context = app(ContactContext::class)->capture($conversation);

    expect($context)->toMatchArray(['kind' => 'returning', 'lookup' => 'unavailable', 'previous_conversations' => 1, 'client' => null])
        ->and($conversation->refresh()->contact_context['lookup'] ?? null)->toBe('unavailable')
        ->and(ContactContext::isUnavailable($conversation))->toBeTrue();
});

it('records an unconfigured lookup when the laratransfer is not configured', function () {
    $this->app->instance(LaraTransferClient::class, new UnconfiguredLaraTransferClient);
    $conversation = Conversation::factory()->for($this->contact)->create();

    $context = app(ContactContext::class)->capture($conversation);

    expect($context)->toMatchArray(['kind' => 'new', 'lookup' => 'unconfigured', 'previous_conversations' => 0, 'client' => null])
        ->and(ContactContext::isUnavailable($conversation))->toBeFalse();
});

it('is not unavailable when the snapshot was never captured', function () {
    $conversation = Conversation::factory()->for($this->contact)->create();

    expect(ContactContext::isUnavailable($conversation))->toBeFalse();
});

it('captures the context of an explicit phone for a simulation', function () {
    $this->fake->withClient('+5511999990000', new ClientLookup('Mariana Exemplo', '2024-05-16', 4, []));
    $simulation = Simulation::factory()->create(['mode' => SimulationMode::Client, 'phone' => '+5511999990000']);

    $context = app(ContactContext::class)->capture($simulation->conversation, '+5511999990000');

    expect($context['kind'])->toBe('client')
        ->and($context['client']['name'])->toBe('Mariana Exemplo')
        ->and($simulation->conversation->refresh()->contact_context)->toBe($context);
});

it('counts the previous conversations of the real contact for a simulation', function () {
    Conversation::factory()->for($this->contact)->closed()->openedAt(now()->subDays(30))->create();
    Conversation::factory()->for($this->contact)->create();
    $simulation = Simulation::factory()->create(['mode' => SimulationMode::Client, 'phone' => '+5511999990000']);

    $context = app(ContactContext::class)->capture($simulation->conversation, '+5511999990000');

    expect($context['kind'])->toBe('returning')
        ->and($context['previous_conversations'])->toBe(1);
});

it('marks a contact with only JetSales legacy as returning and counts each ticket', function () {
    Conversation::factory()->legacy()->for($this->contact)->count(2)->create(['opened_at' => now()->subYear()]);
    $conversation = Conversation::factory()->for($this->contact)->create();

    $context = app(ContactContext::class)->capture($conversation);

    expect($context['kind'])->toBe(ContactContext::KIND_RETURNING)
        ->and($context['previous_conversations'])->toBe(2);
});

it('marks as returning the contact of a conversation brought from the JetSales, even with no other conversation', function () {
    $conversation = Conversation::factory()->for($this->contact)->create(['jetsales_ticket_id' => 700001, 'jetsales_status' => 'open']);

    expect(app(ContactContext::class)->capture($conversation)['kind'])->toBe(ContactContext::KIND_RETURNING);
});

it('finds the client by an other number when the laratransfer does not know the primary yet', function () {
    ContactPhone::factory()->for($this->contact)->create(['phone' => '+5567991110001', 'created_at' => now()->subDays(3)]);
    ContactPhone::factory()->for($this->contact)->create(['phone' => '+5567991110000', 'created_at' => now()->subDay()]);
    $this->fake->withClient('+5567991110001', contactContextLookup(4));
    $conversation = Conversation::factory()->for($this->contact)->create();

    $context = app(ContactContext::class)->capture($conversation);

    expect($context)->toMatchArray(['kind' => 'client', 'lookup' => 'ok'])
        ->and($context['client']['transfers_count'] ?? null)->toBe(4)
        ->and($this->fake->calls())->toBe(3);
});

it('asks the laratransfer once when the primary already finds the client', function () {
    ContactPhone::factory()->for($this->contact)->create(['phone' => '+5567991110000']);
    $this->fake->withClient('+5511999990000', contactContextLookup(2));
    $conversation = Conversation::factory()->for($this->contact)->create();

    $context = app(ContactContext::class)->capture($conversation);

    expect($context['kind'])->toBe('client')
        ->and($this->fake->calls())->toBe(1);
});

it('does not try the other numbers when the laratransfer is unavailable', function () {
    ContactPhone::factory()->for($this->contact)->create(['phone' => '+5567991110000']);
    $this->fake->failing();
    $conversation = Conversation::factory()->for($this->contact)->create();

    $context = app(ContactContext::class)->capture($conversation);

    expect($context)->toMatchArray(['lookup' => 'unavailable', 'client' => null])
        ->and($this->fake->calls())->toBe(1);
});
