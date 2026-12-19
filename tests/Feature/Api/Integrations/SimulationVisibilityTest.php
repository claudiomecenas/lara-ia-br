<?php

use App\Enums\SimulationMode;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Simulation;
use App\Models\Stage;
use App\Models\WhatsappNumber;
use App\Services\LaraTransfer\ClientLookup;
use App\Services\LaraTransfer\LaraTransferClient;
use Tests\Support\FakeLaraTransferClient;

beforeEach(function () {
    config(['services.n8n.secret' => 'segredo-n8n', 'services.n8n.ai_name' => 'Bela']);
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
});

it('serves a simulated conversation to the integration api', function () {
    $simulation = Simulation::factory()->create([
        'conversation_id' => Conversation::factory()->simulation()->for($this->sdr)->for(Contact::factory()->simulation()),
    ]);

    $this->withHeaders(integrationHeaders())->getJson("/api/integrations/conversations/{$simulation->conversation_id}")
        ->assertOk()
        ->assertJsonPath('conversation.id', $simulation->conversation_id)
        ->assertJsonPath('conversation.is_simulation', true);

    $this->withHeaders(integrationHeaders())->postJson("/api/integrations/conversations/{$simulation->conversation_id}/ai-messages", ['body' => 'Oi!'])
        ->assertCreated()
        ->assertJsonPath('message.body', 'Oi!');
});

it('reports is_simulation false for a real conversation', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();

    $this->withHeaders(integrationHeaders())->getJson("/api/integrations/conversations/{$conversation->id}")
        ->assertOk()
        ->assertJsonPath('conversation.is_simulation', false);
});

it('serves the real contact previous conversations to a simulation', function () {
    $contact = Contact::factory()->create(['phone' => '+5511999990000']);
    $closed = Conversation::factory()->for($contact)->for($this->sdr)->closed()->openedAt(now()->subDays(10))->create();
    $simulation = Simulation::factory()->create([
        'conversation_id' => Conversation::factory()->simulation()->for($this->sdr)->for(Contact::factory()->simulation()),
        'mode' => SimulationMode::Client,
        'phone' => '+5511999990000',
    ]);

    $this->withHeaders(integrationHeaders())->getJson("/api/integrations/conversations/{$simulation->conversation_id}")
        ->assertOk()
        ->assertJsonCount(1, 'previous')
        ->assertJsonPath('previous.0.id', $closed->id)
        ->assertJsonPath('has_more_previous', false)
        ->assertJsonPath('conversation.returning', true);

    $later = Conversation::factory()->for($contact)->for($this->sdr)->create(['opened_at' => now()->addMinute()]);

    $this->withHeaders(integrationHeaders())->getJson("/api/integrations/conversations/{$later->id}")
        ->assertOk()
        ->assertJsonCount(1, 'previous')
        ->assertJsonPath('previous.0.id', $closed->id);
});

it('serves no previous conversations to a simulation without a real contact', function () {
    $simulation = Simulation::factory()->create([
        'conversation_id' => Conversation::factory()->simulation()->for($this->sdr)->for(Contact::factory()->simulation()),
    ]);

    $this->withHeaders(integrationHeaders())->getJson("/api/integrations/conversations/{$simulation->conversation_id}")
        ->assertOk()
        ->assertJsonCount(0, 'previous')
        ->assertJsonPath('conversation.returning', false);
});

it('keeps a real conversation unaware of yesterday simulations', function () {
    $contact = Contact::factory()->create(['phone' => '+5511999990000']);
    Simulation::factory()->create([
        'conversation_id' => Conversation::factory()->simulation()->for($this->sdr)->for(Contact::factory()->simulation())->closed()->openedAt(now()->subDay()),
        'mode' => SimulationMode::Client,
        'phone' => '+5511999990000',
    ]);
    $conversation = Conversation::factory()->for($contact)->for($this->sdr)->create();

    $this->withHeaders(integrationHeaders())->getJson("/api/integrations/conversations/{$conversation->id}")
        ->assertOk()
        ->assertJsonCount(0, 'previous')
        ->assertJsonPath('has_more_previous', false)
        ->assertJsonPath('conversation.returning', false);
});

it('re-captures with the real phone when the lookup was unavailable', function () {
    $fake = (new FakeLaraTransferClient)->withClient('+5511999990000', new ClientLookup('Mariana Exemplo', '2024-05-16', 4, []));
    $this->app->instance(LaraTransferClient::class, $fake);
    $simulation = Simulation::factory()->create([
        'conversation_id' => Conversation::factory()->simulation()->for($this->sdr)->for(Contact::factory()->simulation())->state([
            'contact_context' => ['kind' => 'new', 'lookup' => 'unavailable', 'previous_conversations' => 0, 'client' => null, 'fetched_at' => '2026-10-20T10:00:00-03:00'],
        ]),
        'mode' => SimulationMode::Client,
        'phone' => '+5511999990000',
    ]);

    $this->withHeaders(integrationHeaders())->getJson("/api/integrations/conversations/{$simulation->conversation_id}")
        ->assertOk()
        ->assertJsonPath('contact_context.lookup', 'ok')
        ->assertJsonPath('contact_context.kind', 'client')
        ->assertJsonPath('contact_context.client.name', 'Mariana Exemplo');

    expect($fake->calls())->toBe(1);
});

it('counts the real contact JetSales legacy for a simulation without serving it in previous', function () {
    $contact = Contact::factory()->create(['phone' => '+5511999990000']);
    Conversation::factory()->legacy()->for($contact)->for($this->sdr)->openedAt(now()->subYear()->toImmutable())->create();
    $this->app->instance(LaraTransferClient::class, new FakeLaraTransferClient);
    $simulation = Simulation::factory()->create([
        'conversation_id' => Conversation::factory()->simulation()->for($this->sdr)->for(Contact::factory()->simulation()),
        'mode' => SimulationMode::Client,
        'phone' => '+5511999990000',
    ]);
    $simulated = Conversation::withSimulations()->findOrFail($simulation->conversation_id);

    expect(Conversation::realPreviousOf($simulated)->count())->toBe(1);

    $this->withHeaders(integrationHeaders())->getJson("/api/integrations/conversations/{$simulation->conversation_id}")
        ->assertOk()
        ->assertJsonPath('conversation.returning', true)
        ->assertJsonCount(0, 'previous')
        ->assertJsonPath('has_more_previous', false);
});

it('never tells a WhatsApp number for a simulated conversation', function () {
    WhatsappNumber::factory()->default()->create();
    $simulation = Simulation::factory()->create([
        'conversation_id' => Conversation::factory()->simulation()->for($this->sdr)->for(Contact::factory()->simulation()),
        'mode' => SimulationMode::New,
    ]);

    $this->withHeaders(integrationHeaders())->getJson("/api/integrations/conversations/{$simulation->conversation_id}")
        ->assertOk()
        ->assertJsonPath('conversation.whatsapp', null);
});
