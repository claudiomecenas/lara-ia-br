<?php

use App\Enums\MessageType;
use App\Jobs\DeliverWhatsappMessage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    useIntegrationSecret();
    $this->sdr = Stage::factory()->handledByAi()->create(['position' => 0]);
    $this->post = fn (Conversation $conversation, array $data) => $this->postJson(
        "/api/integrations/conversations/{$conversation->id}/ai-messages",
        ['body' => 'Olá! Sou a IA.', ...$data],
        integrationHeaders(),
    );
});

it('refuses the reply to a message the lead has already followed with a newer one', function (bool $simulated) {
    $factory = Conversation::factory()->for($this->sdr);
    $conversation = ($simulated ? $factory->simulation() : $factory)->create(['awaiting_reply_since' => now()->startOfSecond()]);
    [$first, $second] = Message::factory()->count(2)->for($conversation)->create()->all();

    ($this->post)($conversation, ['message_id' => $first->id])
        ->assertStatus(409)
        ->assertExactJson(['message' => 'O lead já mandou uma mensagem mais nova', 'reason' => 'stale_reply']);

    expect(Message::query()->where('type', MessageType::Ai)->count())->toBe(0)
        ->and(Conversation::withSimulations()->findOrFail($conversation->id)->awaiting_reply_since)->not->toBeNull();
    Queue::assertNotPushed(DeliverWhatsappMessage::class);

    ($this->post)($conversation, ['message_id' => $second->id])->assertCreated();

    expect(Message::query()->where('type', MessageType::Ai)->count())->toBe(1);
})->with(['real conversation' => false, 'simulation' => true]);

it('leaves the access key of a refused reply unused', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();
    [$first, $second] = Message::factory()->count(2)->for($conversation)->create()->all();
    $headers = ['X-Ai-Access-Key' => aiAccessKeyFor($conversation)];
    $url = "/api/integrations/conversations/{$conversation->id}/ai-messages";

    $this->postJson($url, ['body' => 'Velha', 'message_id' => $first->id], $headers)->assertJsonPath('reason', 'stale_reply');
    $this->postJson($url, ['body' => 'Nova', 'message_id' => $second->id], $headers)->assertCreated();
});

it('is not made stale by what is not a message of the lead, nor by another conversation', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();
    $inbound = Message::factory()->for($conversation)->create();
    Message::factory()->for($conversation)->ai('Zeta')->create();
    Message::factory()->for($conversation)->note()->create();
    Message::factory()->for($conversation)->event()->create();
    Message::factory()->for(Conversation::factory()->for($this->sdr))->create();

    ($this->post)($conversation, ['message_id' => $inbound->id])->assertCreated();
});

it('answers 422 when the message is not one of the lead in this conversation', function (string $case) {
    $conversation = Conversation::factory()->for($this->sdr)->create();
    Message::factory()->for($conversation)->create();

    $data = match ($case) {
        'missing' => [],
        'not a number' => ['message_id' => 'abc'],
        'unknown' => ['message_id' => 999999],
        'of another conversation' => ['message_id' => Message::factory()->for(Conversation::factory()->for($this->sdr))->create()->id],
        'of the team' => ['message_id' => Message::factory()->for($conversation)->outbound(User::factory()->create())->create()->id],
    };

    ($this->post)($conversation, $data)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'message_id' => $case === 'missing' ? 'Informe a mensagem do lead que a resposta atende.' : 'A mensagem informada não é do lead desta conversa.',
        ]);

    expect(Message::query()->where('type', MessageType::Ai)->count())->toBe(0);
})->with(['missing', 'not a number', 'unknown', 'of another conversation', 'of the team']);

it('keeps the 409 of a conversation outside the AI without a reason', function () {
    $conversation = Conversation::factory()->for(Stage::factory()->create())->create();
    $inbound = Message::factory()->for($conversation)->create();

    ($this->post)($conversation, ['message_id' => $inbound->id])
        ->assertStatus(409)
        ->assertExactJson(['message' => 'A conversa não está com a IA']);
});
