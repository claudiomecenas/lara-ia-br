<?php

use App\Actions\Atendimento\AddConversationNote;
use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Events\ConversationChanged;
use App\Events\MessageReceived;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Jobs\DeliverWhatsappMessage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

it('records a team note', function () {
    $user = User::factory()->create(['name' => 'Ingrid Souza']);
    $conversation = Conversation::factory()->assignedTo($user)->create();

    $message = app(AddConversationNote::class)->handle($conversation, $user, "  Cliente quer van de 15 lugares.\n ");

    $message->refresh();
    expect($message->type)->toBe(MessageType::Note)
        ->and($message->kind)->toBe(MessageKind::Text)
        ->and($message->user_id)->toBe($user->id)
        ->and($message->sender_name)->toBe('Ingrid Souza')
        ->and($message->body)->toBe('Cliente quer van de 15 lugares.')
        ->and($message->meta)->toBe(['note' => 'team'])
        ->and($message->delivery_status)->toBeNull();
});

it('changes nothing else in the conversation', function () {
    Queue::fake();
    Event::fake([MessageReceived::class]);
    $api = fakeWhatsapp();
    $user = User::factory()->create();
    $conversation = Conversation::factory()->assignedTo($user)->create([
        'awaiting_reply_since' => now()->subHour(),
        'last_message_at' => now()->subMinutes(30),
        'last_message_preview' => 'Quero um transfer',
        'unread_count' => 2,
    ]);
    $before = $conversation->fresh()->only(['awaiting_reply_since', 'last_message_at', 'last_message_preview', 'unread_count', 'assigned_user_id']);

    app(AddConversationNote::class)->handle($conversation, $user, 'Nota interna');

    expect($conversation->fresh()->only(['awaiting_reply_since', 'last_message_at', 'last_message_preview', 'unread_count', 'assigned_user_id']))->toEqual($before);
    Queue::assertNotPushed(DeliverWhatsappMessage::class);
    Event::assertNotDispatched(MessageReceived::class);
    expect($api->sent)->toBeEmpty();
});

it('tells the open screens', function () {
    Event::fake([ConversationChanged::class]);
    $conversation = Conversation::factory()->create();

    app(AddConversationNote::class)->handle($conversation, User::factory()->create(), 'Nota');

    Event::assertDispatched(ConversationChanged::class, fn (ConversationChanged $event): bool => $event->conversationId === $conversation->id);
});

it('works whatever the state of an open conversation', function (Closure $make) {
    $user = User::factory()->create();
    $conversation = $make();

    $message = app(AddConversationNote::class)->handle($conversation, $user, 'Nota');

    expect($message->exists)->toBeTrue()
        ->and($message->conversation_id)->toBe($conversation->id);
})->with([
    'with the Bela' => fn () => Conversation::factory()->for(Stage::factory()->handledByAi())->create(),
    'pending' => fn () => Conversation::factory()->create(),
    'with another attendant' => fn () => Conversation::factory()->assignedTo(User::factory()->create())->create(),
    'window closed' => fn () => Conversation::factory()->create(['last_inbound_at' => now()->subDays(3)]),
    'simulation' => fn () => Conversation::factory()->simulation()->create(),
]);

it('refuses', function (Closure $make, string $body, string $message) {
    expect(fn () => app(AddConversationNote::class)->handle($make(), User::factory()->create(), $body))
        ->toThrow(ConversationActionNotAllowed::class, $message);
})->with([
    'closed' => [fn () => Conversation::factory()->closed()->create(), 'Nota', 'Conversa fechada não recebe nota'],
    'legacy' => [fn () => Conversation::factory()->legacy()->create(), 'Nota', 'Conversa fechada não recebe nota'],
    'blank' => [fn () => Conversation::factory()->create(), "  \n ", 'Escreva a nota antes de enviar'],
    'too long' => [fn () => Conversation::factory()->create(), str_repeat('a', 2001), 'A nota passa de 2.000 caracteres'],
]);

it('accepts exactly 2000 characters', function () {
    $message = app(AddConversationNote::class)->handle(Conversation::factory()->create(), User::factory()->create(), str_repeat('á', 2000));

    expect(mb_strlen($message->body))->toBe(2000);
});

it('marks a team note written while the AI attends as guidance for the AI', function () {
    $conversation = Conversation::factory()->for(Stage::factory()->handledByAi())->create();

    $message = app(AddConversationNote::class)->handle($conversation, User::factory()->create(), 'Ofereça a van executiva');

    expect($message->refresh()->meta)->toBe(['note' => 'team', 'for_ai' => true])
        ->and($message->isAiGuidance())->toBeTrue();
});

it('does not mark as guidance a team note written in a human stage', function () {
    $user = User::factory()->create();
    $conversation = Conversation::factory()->assignedTo($user)->create();

    $message = app(AddConversationNote::class)->handle($conversation, $user, 'Cliente fechou com a van');

    expect($message->refresh()->meta)->toBe(['note' => 'team'])
        ->and($message->isAiGuidance())->toBeFalse();
});

it('never marks a transfer note as guidance, even in the AI stage', function () {
    $conversation = Conversation::factory()->for(Stage::factory()->handledByAi())->create();

    $message = app(AddConversationNote::class)->handle($conversation, User::factory()->create(), 'Passo para a logística', Message::NOTE_TRANSFER);

    expect($message->refresh()->meta)->toBe(['note' => 'transfer'])
        ->and($message->isAiGuidance())->toBeFalse();
});

it('refuses an unknown mark', function () {
    expect(fn () => app(AddConversationNote::class)->handle(Conversation::factory()->create(), User::factory()->create(), 'Nota', 'outra'))
        ->toThrow(InvalidArgumentException::class);
});
