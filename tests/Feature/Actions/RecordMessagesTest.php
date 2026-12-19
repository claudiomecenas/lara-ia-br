<?php

use App\Actions\Atendimento\MarkConversationAsRead;
use App\Actions\Atendimento\RecordAiMessage;
use App\Actions\Atendimento\RecordConversationEvent;
use App\Actions\Atendimento\RecordInboundMessage;
use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use App\Support\InboundWhatsappMessage;

it('records an event message', function () {
    $conversation = Conversation::factory()->create();

    $event = app(RecordConversationEvent::class)->handle($conversation, 'Algo aconteceu');

    expect($event->type)->toBe(MessageType::Event)
        ->and($event->body)->toBe('Algo aconteceu')
        ->and($event->user_id)->toBeNull();
});

it('records an inbound message, updating preview and unread count', function () {
    $conversation = Conversation::factory()->create(['unread_count' => 1]);

    $message = app(RecordInboundMessage::class)->handle($conversation, 'Bom dia!');

    $conversation->refresh();
    expect($message->type)->toBe(MessageType::Inbound)
        ->and($conversation->last_message_preview)->toBe('Bom dia!')
        ->and($conversation->unread_count)->toBe(2);
});

it('truncates the preview of very long inbound messages', function () {
    $conversation = Conversation::factory()->create();

    app(RecordInboundMessage::class)->handle($conversation, str_repeat('a', 4000));

    expect(mb_strlen((string) $conversation->refresh()->last_message_preview))->toBeLessThanOrEqual(123);
});

it('refuses customer messages on a closed conversation', function () {
    $conversation = Conversation::factory()->closed()->create();

    app(RecordInboundMessage::class)->handle($conversation, 'Oi, voltei');
})->throws(ConversationActionNotAllowed::class, 'A conversa está fechada');

it('records an ai message while the conversation is with the ai', function () {
    $conversation = Conversation::factory()->for(Stage::factory()->handledByAi())->create();

    $message = app(RecordAiMessage::class)->handle($conversation, 'Olá! Sou a Bela.', 'Bela');

    expect($message->type)->toBe(MessageType::Ai)
        ->and($message->sender_name)->toBe('Bela')
        ->and($conversation->refresh()->last_message_preview)->toBe('Olá! Sou a Bela.');
});

it('refuses ai messages outside the ai stage', function () {
    $conversation = Conversation::factory()->create();

    app(RecordAiMessage::class)->handle($conversation, 'Oi', 'Bela');
})->throws(ConversationActionNotAllowed::class, 'A conversa não está com a IA');

it('marks a conversation as read', function () {
    $conversation = Conversation::factory()->create(['unread_count' => 4]);

    app(MarkConversationAsRead::class)->handle($conversation);

    expect($conversation->refresh()->unread_count)->toBe(0);
});

it('refuses customer messages through a stale instance when the conversation was closed meanwhile', function () {
    $conversation = Conversation::factory()->assignedTo(User::factory()->create())->create();
    $stale = Conversation::query()->findOrFail($conversation->id);
    $conversation->forceFill(['closed_at' => now()])->save();

    expect(fn () => app(RecordInboundMessage::class)->handle($stale, 'Oi, ainda estão aí?'))
        ->toThrow(ConversationActionNotAllowed::class);
    expect($conversation->refresh()->messages()->count())->toBe(0);
});

it('refuses ai messages through a stale instance after a human took over', function () {
    $ai = Stage::factory()->handledByAi()->create(['position' => 0]);
    $human = Stage::factory()->create(['position' => 1]);
    $conversation = Conversation::factory()->for($ai)->create();
    $stale = Conversation::query()->findOrFail($conversation->id);
    $conversation->forceFill(['stage_id' => $human->id])->save();

    expect(fn () => app(RecordAiMessage::class)->handle($stale, 'Oi', 'Bela'))
        ->toThrow(ConversationActionNotAllowed::class);
    expect($conversation->messages()->count())->toBe(0);
});

it('records whatsapp details from the inbound dto', function () {
    $conversation = Conversation::factory()->create();
    $inbound = InboundWhatsappMessage::fromMeta(
        ['from' => '5511999990000', 'id' => 'wamid.audio-1', 'type' => 'audio', 'audio' => ['id' => 'media-1', 'mime_type' => 'audio/ogg']],
        [],
    );

    $message = app(RecordInboundMessage::class)->handle($conversation, $inbound->body, $inbound);

    $fresh = Message::query()->findOrFail($message->id);
    expect($fresh->type)->toBe(MessageType::Inbound)
        ->and($fresh->kind)->toBe(MessageKind::Audio)
        ->and($fresh->wamid)->toBe('wamid.audio-1')
        ->and($fresh->body)->toBe('Transcrevendo…')
        ->and($fresh->meta)->toBe(['media_id' => 'media-1', 'mime' => 'audio/ogg', 'transcription' => Message::TRANSCRIPTION_PENDING])
        ->and($fresh->media_path)->toBeNull()
        ->and($conversation->refresh()->last_message_preview)->toBe('Transcrevendo…');
});

it('records plain text when the dto carries no meta', function () {
    $conversation = Conversation::factory()->create();
    $inbound = InboundWhatsappMessage::fromMeta(['from' => '5511999990000', 'id' => 'wamid.text-1', 'type' => 'text', 'text' => ['body' => 'Oi']], []);

    $message = app(RecordInboundMessage::class)->handle($conversation, $inbound->body, $inbound);

    expect($message->kind)->toBe(MessageKind::Text)
        ->and($message->wamid)->toBe('wamid.text-1')
        ->and($message->meta)->toBeNull();
});
