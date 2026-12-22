<?php

use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use Carbon\CarbonImmutable;

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-10-19 15:00:00');
    ClosingReason::factory()->create(['name' => 'Sem resposta']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function silentConversation(Stage $stage, int $hoursAgo): Conversation
{
    return Conversation::factory()->for($stage)->create([
        'last_message_at' => now()->subHours($hoursAgo),
        'last_message_preview' => 'Qual a data da viagem?',
    ]);
}

it('closes ai conversations silent for longer than the limit, without review', function () {
    $stage = Stage::factory()->handledByAi()->create();
    $conversation = silentConversation($stage, 25);
    Message::factory()->for($conversation)->ai()->create(['created_at' => now()->subHours(25)]);

    $this->artisan('ai:close-silent')->expectsOutput('Fechadas: 1')->assertSuccessful();

    $conversation->refresh();
    expect($conversation->isOpen())->toBeFalse()
        ->and($conversation->closingReason->name)->toBe('Sem resposta')
        ->and($conversation->closed_by_ai)->toBeTrue()
        ->and($conversation->ai_closure_reviewed_at)->not->toBeNull()
        ->and($conversation->summary)->toContain('após 1 mensagem da IA')
        ->and($conversation->summary)->toContain('Qual a data da viagem?');
});

it('keeps conversations where the lead spoke last, recent ones and human ones', function () {
    $ai = Stage::factory()->handledByAi()->create();
    $human = Stage::factory()->create();

    $leadSpoke = silentConversation($ai, 30);
    Message::factory()->for($leadSpoke)->ai()->create(['created_at' => now()->subHours(40)]);
    Message::factory()->for($leadSpoke)->create(['created_at' => now()->subHours(30)]);

    $recent = silentConversation($ai, 2);
    Message::factory()->for($recent)->ai()->create(['created_at' => now()->subHours(2)]);

    $humanStage = silentConversation($human, 48);
    Message::factory()->for($humanStage)->ai()->create(['created_at' => now()->subHours(48)]);

    $this->artisan('ai:close-silent')->expectsOutput('Fechadas: 0')->assertSuccessful();

    expect($leadSpoke->refresh()->isOpen())->toBeTrue()
        ->and($recent->refresh()->isOpen())->toBeTrue()
        ->and($humanStage->refresh()->isOpen())->toBeTrue();
});

it('is idempotent', function () {
    $stage = Stage::factory()->handledByAi()->create();
    $conversation = silentConversation($stage, 25);
    Message::factory()->for($conversation)->ai()->create(['created_at' => now()->subHours(25)]);

    $this->artisan('ai:close-silent')->expectsOutput('Fechadas: 1');
    $this->artisan('ai:close-silent')->expectsOutput('Fechadas: 0');
});

it('fails loudly and closes nothing when the no-reply reason is inactive', function () {
    ClosingReason::query()->where('name', 'Sem resposta')->update(['is_active' => false]);
    $stage = Stage::factory()->handledByAi()->create();
    $conversation = silentConversation($stage, 25);
    Message::factory()->for($conversation)->ai()->create(['created_at' => now()->subHours(25)]);

    $this->artisan('ai:close-silent')
        ->expectsOutputToContain('Motivo "Sem resposta" indisponível')
        ->assertExitCode(1);

    expect($conversation->refresh()->isOpen())->toBeTrue();
});

it('leaves simulated conversations alone', function () {
    $stage = Stage::factory()->handledByAi()->create();
    $simulated = Conversation::factory()->for($stage)->simulation()->for(Contact::factory()->simulation())->create([
        'last_message_at' => now()->subHours(25),
        'last_message_preview' => 'Qual a data da viagem?',
    ]);
    Message::factory()->for($simulated)->ai()->create(['created_at' => now()->subHours(25)]);

    $this->artisan('ai:close-silent')->expectsOutput('Fechadas: 0')->assertSuccessful();

    expect(Conversation::withSimulations()->findOrFail($simulated->id)->isOpen())->toBeTrue();
});

it('keeps a conversation whose last reply of the AI did not reach the lead', function (string $status) {
    $stage = Stage::factory()->handledByAi()->create();
    $conversation = silentConversation($stage, 25);
    Message::factory()->for($conversation)->ai()->create(['created_at' => now()->subHours(25), 'delivery_status' => $status]);

    $this->artisan('ai:close-silent')->expectsOutput('Fechadas: 0')->assertSuccessful();

    expect($conversation->refresh()->isOpen())->toBeTrue();
})->with(['failed', 'pending']);

it('closes a conversation whose last reply of the AI was delivered', function (string $status) {
    $stage = Stage::factory()->handledByAi()->create();
    $conversation = silentConversation($stage, 25);
    Message::factory()->for($conversation)->ai()->create(['created_at' => now()->subHours(25), 'delivery_status' => $status]);

    $this->artisan('ai:close-silent')->expectsOutput('Fechadas: 1')->assertSuccessful();

    expect($conversation->refresh()->isOpen())->toBeFalse();
})->with(['sent', 'delivered', 'read']);
