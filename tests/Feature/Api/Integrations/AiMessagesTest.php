<?php

use App\Enums\DeliveryStatus;
use App\Enums\MessageType;
use App\Jobs\DeliverWhatsappMessage;
use App\Models\AiAccessKey;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    useIntegrationSecret();
    useAiConfiguration(['name' => 'Zeta']);
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->atendimento = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    // Every reply answers the last message of the lead; a conversation without one gets it here.
    $this->leadMessage = fn (int $id): int => Message::query()->where('conversation_id', $id)->where('type', MessageType::Inbound)->max('id')
        ?? Message::factory()->create(['conversation_id' => $id])->id;
    $this->post = fn (int $id, array $data, ?array $headers = null) => $this->postJson(
        "/api/integrations/conversations/{$id}/ai-messages",
        ['message_id' => $data['message_id'] ?? ($this->leadMessage)($id), ...$data],
        $headers ?? integrationHeaders(),
    );
});

it('records the ai reply with the configured name', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();

    $response = ($this->post)($conversation->id, ['body' => 'Olá! Sou a IA, da Loja Exemplo.'])->assertCreated();

    $message = Message::query()->where('type', MessageType::Ai)->firstOrFail();
    $response->assertJsonPath('message.id', $message->id)
        ->assertJsonPath('message.type', 'ai')
        ->assertJsonPath('message.kind', 'text')
        ->assertJsonPath('message.body', 'Olá! Sou a IA, da Loja Exemplo.')
        ->assertJsonPath('message.created_at', $message->created_at?->toIso8601String());
    expect($message->sender_name)->toBe('Zeta')
        ->and($conversation->refresh()->last_message_preview)->toBe('Olá! Sou a IA, da Loja Exemplo.');
});

it('answers 404 for an unknown conversation', function () {
    ($this->post)(999999, ['body' => 'Oi', 'message_id' => 1])->assertNotFound()->assertJsonPath('message', 'Recurso não encontrado');
});

it('answers 409 when the conversation is closed or with a human', function () {
    $closed = Conversation::factory()->for($this->sdr)->closed()->create();
    $human = Conversation::factory()->for($this->atendimento)->create();

    ($this->post)($closed->id, ['body' => 'Oi'])->assertStatus(409)->assertJsonPath('message', 'A conversa não está com a IA');
    ($this->post)($human->id, ['body' => 'Oi'])->assertStatus(409)->assertJsonPath('message', 'A conversa não está com a IA');
    expect(Message::query()->where('type', MessageType::Ai)->count())->toBe(0);
});

it('validates the body in portuguese', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();

    ($this->post)($conversation->id, [])->assertUnprocessable()->assertJsonPath('message', 'Informe o texto da mensagem.');
    ($this->post)($conversation->id, ['body' => '   '])->assertUnprocessable()->assertJsonValidationErrors(['body']);
    ($this->post)($conversation->id, ['body' => str_repeat('a', 4001)])->assertUnprocessable()->assertJsonPath('message', 'A mensagem pode ter no máximo 4000 caracteres.');
    expect(Message::query()->where('type', MessageType::Ai)->count())->toBe(0);
});

it('records the Meta id of the reply and answers a retry with the same message', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();

    $first = ($this->post)($conversation->id, ['body' => 'Fazemos sim!', 'wamid' => 'wamid.bela1'])->assertCreated();
    $second = ($this->post)($conversation->id, ['body' => 'Fazemos sim!', 'wamid' => 'wamid.bela1'])->assertOk();

    expect(Message::query()->where('type', MessageType::Ai)->count())->toBe(1)
        ->and(Message::query()->where('type', MessageType::Ai)->firstOrFail()->wamid)->toBe('wamid.bela1')
        ->and($second->json())->toBe($first->json());
});

it('does not count activity again on a retry', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();
    ($this->post)($conversation->id, ['body' => 'Oi', 'wamid' => 'wamid.bela1'])->assertCreated();
    $before = $conversation->refresh()->last_message_at;
    $this->travel(5)->minutes();

    ($this->post)($conversation->id, ['body' => 'Oi', 'wamid' => 'wamid.bela1'])->assertOk();

    expect($conversation->refresh()->last_message_at->equalTo($before))->toBeTrue();
});

it('still answers the retry when the conversation has left the ai meanwhile', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();
    $first = ($this->post)($conversation->id, ['body' => 'Oi', 'wamid' => 'wamid.bela1'])->assertCreated();
    $conversation->forceFill(['stage_id' => $this->atendimento->id])->save();

    ($this->post)($conversation->id, ['body' => 'Oi', 'wamid' => 'wamid.bela1'])
        ->assertOk()
        ->assertJsonPath('message.id', $first->json('message.id'));
    ($this->post)($conversation->id, ['body' => 'Outra', 'wamid' => 'wamid.bela2'])->assertStatus(409);
});

it('records the reply without the Meta id when it belongs to another conversation', function () {
    $other = Conversation::factory()->for($this->sdr)->create();
    ($this->post)($other->id, ['body' => 'Oi', 'wamid' => 'wamid.bela1'])->assertCreated();
    $conversation = Conversation::factory()->for($this->sdr)->create();

    $response = ($this->post)($conversation->id, ['body' => 'Olá', 'wamid' => 'wamid.bela1'])->assertCreated();

    expect(Message::query()->findOrFail($response->json('message.id'))->wamid)->toBeNull();
});

it('records the reply without the Meta id when an inbound message already has it', function (bool $sameConversation) {
    $conversation = Conversation::factory()->for($this->sdr)->create();
    $owner = $sameConversation ? $conversation : Conversation::factory()->for($this->sdr)->create();
    $inbound = Message::factory()->for($owner)->withWamid('wamid.colide1')->create();

    $response = ($this->post)($conversation->id, ['body' => 'Olá', 'wamid' => 'wamid.colide1'])->assertCreated();

    $recorded = Message::query()->findOrFail($response->json('message.id'));
    expect($recorded->id)->not->toBe($inbound->id)
        ->and($recorded->type)->toBe(MessageType::Ai)
        ->and($recorded->conversation_id)->toBe($conversation->id)
        ->and($recorded->wamid)->toBeNull()
        ->and($response->json('message.body'))->toBe('Olá');
})->with(['same conversation' => true, 'another conversation' => false]);

it('records a reply without wamid and treats an empty one as absent', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();

    ($this->post)($conversation->id, ['body' => 'Um'])->assertCreated();
    ($this->post)($conversation->id, ['body' => 'Dois', 'wamid' => '  '])->assertCreated();

    expect(Message::query()->whereNotNull('wamid')->count())->toBe(0);
});

it('rejects a wamid longer than 100 characters', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();

    ($this->post)($conversation->id, ['body' => 'Oi', 'wamid' => str_repeat('a', 101)])->assertUnprocessable()->assertJsonValidationErrors(['wamid']);
    expect(Message::query()->where('type', MessageType::Ai)->count())->toBe(0);
});

it('records the reply of a real conversation as pending and queues its delivery', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();

    $id = ($this->post)($conversation->id, ['body' => 'Olá!', 'input_tokens' => 1200, 'output_tokens' => 0])->assertCreated()->json('message.id');

    expect(Message::query()->findOrFail($id)->delivery_status)->toBe(DeliveryStatus::Pending);
    Queue::assertPushedOn('whatsapp', DeliverWhatsappMessage::class, fn (DeliverWhatsappMessage $job): bool => $job->messageId === $id);
    Queue::assertPushed(DeliverWhatsappMessage::class, 1);
});

it('records the reply of a simulation without a delivery', function () {
    $conversation = Conversation::factory()->for($this->sdr)->simulation()->create();

    $id = ($this->post)($conversation->id, ['body' => 'Olá!'])->assertCreated()->json('message.id');

    expect(Message::query()->findOrFail($id)->delivery_status)->toBeNull();
    Queue::assertNotPushed(DeliverWhatsappMessage::class);
});

it('takes a reply that brings the Meta id as already sent and does not send it again', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();

    $id = ($this->post)($conversation->id, ['body' => 'Olá!', 'wamid' => 'wamid.enviada1'])->assertCreated()->json('message.id');

    expect(Message::query()->findOrFail($id)->delivery_status)->toBe(DeliveryStatus::Sent);
    Queue::assertNotPushed(DeliverWhatsappMessage::class);
});

it('rejects tokens that are not whole numbers from zero up', function (string $field, mixed $value) {
    $conversation = Conversation::factory()->for($this->sdr)->create();

    ($this->post)($conversation->id, ['body' => 'Oi', $field => $value])->assertUnprocessable()->assertJsonValidationErrors([$field]);

    expect(Message::query()->where('type', MessageType::Ai)->count())->toBe(0);
})->with(['input_tokens', 'output_tokens'])->with(['negative' => -1, 'fraction' => 1.5, 'text' => 'muitos']);

it('records one reply per access key and answers the repetition with it', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();
    $headers = ['X-Ai-Access-Key' => aiAccessKeyFor($conversation)];

    $first = ($this->post)($conversation->id, ['body' => 'Primeira'], $headers)->assertCreated();
    expect(AiAccessKey::query()->sole()->recorded_message_id)->toBe($first->json('message.id'));

    // Neither a newer message of the lead nor the end of the attendance by the AI changes the answer.
    $answered = ($this->leadMessage)($conversation->id);
    Message::factory()->for($conversation)->create();
    ($this->post)($conversation->id, ['body' => 'Segunda', 'message_id' => $answered], $headers)->assertOk()->assertExactJson($first->json());

    $conversation->refresh()->forceFill(['stage_id' => $this->atendimento->id])->save();
    ($this->post)($conversation->id, ['body' => 'Terceira'], $headers)->assertOk()->assertJsonPath('message.body', 'Primeira');

    expect(Message::query()->where('type', MessageType::Ai)->count())->toBe(1);
    Queue::assertPushed(DeliverWhatsappMessage::class, 1);
});

it('records again in the same conversation with the key of another call', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();

    foreach (['Primeira', 'Segunda'] as $body) {
        ($this->post)($conversation->id, ['body' => $body], ['X-Ai-Access-Key' => aiAccessKeyFor($conversation)])->assertCreated();
    }

    expect(Message::query()->where('type', MessageType::Ai)->count())->toBe(2);
});
