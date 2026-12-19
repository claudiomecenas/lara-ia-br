<?php

use App\Actions\Atendimento\SendAgentMessage;
use App\Enums\DeliveryStatus;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Jobs\DeliverWhatsappMessage;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use App\Models\WhatsappNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;

it('sends an agent message, updating preview and clearing unread', function () {
    $user = User::factory()->create(['name' => 'Ingrid']);
    $conversation = Conversation::factory()->assignedTo($user)->create(['unread_count' => 3]);

    $message = app(SendAgentMessage::class)->handle($conversation, $user, 'Olá, tudo bem?');

    $conversation->refresh();
    expect($message->type)->toBe(MessageType::Outbound)
        ->and($message->user_id)->toBe($user->id)
        ->and($message->sender_name)->toBe('Ingrid')
        ->and($conversation->last_message_preview)->toBe('Olá, tudo bem?')
        ->and($conversation->unread_count)->toBe(0);
});

it('accepts a pending conversation when replying to it', function () {
    $user = User::factory()->create(['name' => 'Aliah']);
    $conversation = Conversation::factory()->create();

    app(SendAgentMessage::class)->handle($conversation, $user, 'Oi!');

    expect($conversation->refresh()->assigned_user_id)->toBe($user->id)
        ->and($conversation->messages()->where('type', MessageType::Event)->value('body'))
        ->toBe('Aliah aceitou o atendimento');
});

it('refuses to send to a closed conversation', function () {
    $conversation = Conversation::factory()->closed()->create();

    app(SendAgentMessage::class)->handle($conversation, User::factory()->create(), 'Oi');
})->throws(ConversationActionNotAllowed::class, 'Esta conversa não aceita mensagens');

it('refuses to send while the ai handles the conversation', function () {
    $conversation = Conversation::factory()->for(Stage::factory()->handledByAi())->create();

    app(SendAgentMessage::class)->handle($conversation, User::factory()->create(), 'Oi');
})->throws(ConversationActionNotAllowed::class, 'Esta conversa não aceita mensagens');

it('refuses to send through a stale instance of a conversation someone closed', function () {
    $conversation = Conversation::factory()->create();
    $stale = Conversation::query()->findOrFail($conversation->id);
    $conversation->forceFill(['closed_at' => now()])->save();

    expect(fn () => app(SendAgentMessage::class)->handle($stale, User::factory()->create(), 'Oi'))
        ->toThrow(ConversationActionNotAllowed::class);
    expect($conversation->messages()->where('type', MessageType::Outbound)->count())->toBe(0);
});

it("hands a colleague's conversation over to whoever replies", function () {
    $aliah = User::factory()->create(['name' => 'Aliah']);
    $ingrid = User::factory()->create(['name' => 'Ingrid']);
    $conversation = Conversation::factory()->assignedTo($aliah)->create();

    $message = app(SendAgentMessage::class)->handle($conversation, $ingrid, 'Oi, vou continuar seu atendimento.');

    $event = $conversation->messages()->where('type', MessageType::Event)->latest('id')->firstOrFail();
    expect($conversation->refresh()->assigned_user_id)->toBe($ingrid->id)
        ->and($event->body)->toBe('Atendimento transferido de Aliah para Ingrid')
        ->and($event->id)->toBeLessThan($message->id);
});

it("ends with no wait for a reply after taking over a colleague's conversation by replying", function (?string $waitingSince) {
    $aliah = User::factory()->create();
    $ingrid = User::factory()->create();
    $conversation = Conversation::factory()->assignedTo($aliah)->create([
        'awaiting_reply_since' => $waitingSince === null ? null : CarbonImmutable::parse($waitingSince),
    ]);

    app(SendAgentMessage::class)->handle($conversation, $ingrid, 'Oi, vou continuar seu atendimento.');

    expect($conversation->refresh()->assigned_user_id)->toBe($ingrid->id)
        ->and($conversation->awaiting_reply_since)->toBeNull();
})->with([
    'waiting for a reply' => ['2026-11-16 10:00:00'],
    'not waiting' => [null],
]);

it('hands over a conversation of a higher-level user too', function () {
    $manager = loginAsManager();
    $attendant = loginAsAttendant();
    $conversation = Conversation::factory()->assignedTo($manager)->create();

    app(SendAgentMessage::class)->handle($conversation, $attendant, 'Assumo daqui.');

    expect($conversation->refresh()->assigned_user_id)->toBe($attendant->id);
});

it('keeps the attendant and records no transfer on their own conversation', function () {
    $user = User::factory()->create();
    $conversation = Conversation::factory()->assignedTo($user)->create();

    app(SendAgentMessage::class)->handle($conversation, $user, 'Tudo certo?');

    expect($conversation->refresh()->assigned_user_id)->toBe($user->id)
        ->and($conversation->messages()->where('type', MessageType::Event)->exists())->toBeFalse();
});

it('keeps recording without sending while WhatsApp is not configured', function () {
    Queue::fake();
    $user = User::factory()->create();
    $conversation = Conversation::factory()->assignedTo($user)->create();

    $message = app(SendAgentMessage::class)->handle($conversation, $user, 'Olá');

    expect($message->fresh()->delivery_status)->toBeNull();
    Queue::assertNothingPushed();
});

it('queues the delivery of a reply sent inside the 24h window', function () {
    Queue::fake();
    fakeWhatsapp();
    WhatsappNumber::factory()->default()->create();
    $user = User::factory()->create();
    $conversation = Conversation::factory()->assignedTo($user)->withWindowOpen()->create();

    $message = app(SendAgentMessage::class)->handle($conversation, $user, 'Olá, tudo bem?');

    expect($message->fresh()->delivery_status)->toBe(DeliveryStatus::Pending)
        ->and($message->fresh()->wamid)->toBeNull();
    Queue::assertPushedOn('whatsapp', DeliverWhatsappMessage::class, fn (DeliverWhatsappMessage $job): bool => $job->messageId === $message->id);
});

it('refuses free text outside the 24h window, before taking the conversation', function () {
    Queue::fake();
    fakeWhatsapp();
    WhatsappNumber::factory()->default()->create();
    $user = User::factory()->create();
    $conversation = Conversation::factory()->create(['last_inbound_at' => now()->subHours(25)]);

    expect(fn () => app(SendAgentMessage::class)->handle($conversation, $user, 'Olá'))
        ->toThrow(ConversationActionNotAllowed::class, 'Fora da janela de 24 horas: envie uma mensagem de retomada');

    expect($conversation->fresh()->assigned_user_id)->toBeNull()
        ->and($conversation->messages()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('refuses to send while no WhatsApp number is active', function () {
    Queue::fake();
    fakeWhatsapp();
    WhatsappNumber::factory()->default()->inactive()->create();
    $user = User::factory()->create();
    $conversation = Conversation::factory()->assignedTo($user)->withWindowOpen()->create();

    expect(fn () => app(SendAgentMessage::class)->handle($conversation, $user, 'Olá'))
        ->toThrow(ConversationActionNotAllowed::class, 'Nenhum número do WhatsApp ativo: cadastre um em Números do WhatsApp');

    Queue::assertNothingPushed();
});

it('never sends a simulated conversation over WhatsApp', function () {
    Queue::fake();
    fakeWhatsapp();
    WhatsappNumber::factory()->default()->create();
    $user = User::factory()->create();
    $conversation = Conversation::factory()->simulation()->for(Contact::factory()->simulation())->assignedTo($user)->create();

    $message = app(SendAgentMessage::class)->handle($conversation, $user, 'Olá');

    expect($message->fresh()->delivery_status)->toBeNull();
    Queue::assertNothingPushed();
});

it('records the quoted message of a reply', function () {
    $user = User::factory()->create();
    $conversation = Conversation::factory()->assignedTo($user)->create();
    $quoted = Message::factory()->withWamid('wamid.quoted')->create(['conversation_id' => $conversation->id]);

    $message = app(SendAgentMessage::class)->handle($conversation, $user, 'Sim, confirmado', $quoted->id);

    expect($message->reply_to_message_id)->toBe($quoted->id);
});

it('records no quote when none is given', function () {
    $user = User::factory()->create();
    $conversation = Conversation::factory()->assignedTo($user)->create();

    expect(app(SendAgentMessage::class)->handle($conversation, $user, 'Oi')->reply_to_message_id)->toBeNull();
});

it('refuses to quote a message it cannot quote and writes nothing', function (Closure $target) {
    $user = User::factory()->create();
    $conversation = Conversation::factory()->assignedTo($user)->create();
    $id = $target($conversation);
    $before = Message::query()->count();

    expect(fn () => app(SendAgentMessage::class)->handle($conversation, $user, 'Oi', $id))
        ->toThrow(ConversationActionNotAllowed::class, 'Não é possível responder a esta mensagem.');

    expect(Message::query()->count())->toBe($before);
})->with([
    'other conversation' => [fn (Conversation $c) => Message::factory()->withWamid('wamid.other')->create()->id],
    'note' => [fn (Conversation $c) => Message::factory()->note()->withWamid('wamid.note')->create(['conversation_id' => $c->id])->id],
    'event' => [fn (Conversation $c) => Message::factory()->event()->withWamid('wamid.event')->create(['conversation_id' => $c->id])->id],
    'no wamid' => [fn (Conversation $c) => Message::factory()->create(['conversation_id' => $c->id])->id],
    'missing' => [fn (Conversation $c) => 999999],
]);
