<?php

use App\Actions\Atendimento\AddConversationNote;
use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Storage;

it('counts only customer, agent and ai messages as activity', function () {
    expect(MessageType::Inbound->countsAsActivity())->toBeTrue()
        ->and(MessageType::Outbound->countsAsActivity())->toBeTrue()
        ->and(MessageType::Ai->countsAsActivity())->toBeTrue()
        ->and(MessageType::Note->countsAsActivity())->toBeFalse()
        ->and(MessageType::Event->countsAsActivity())->toBeFalse();
});

it('belongs to a conversation and optionally to an author', function () {
    $user = User::factory()->create();
    $message = Message::factory()->outbound($user)->create();

    expect($message->conversation)->toBeInstanceOf(Conversation::class)
        ->and($message->author?->is($user))->toBeTrue()
        ->and($message->type)->toBe(MessageType::Outbound)
        ->and($message->sender_name)->toBe($user->name);
});

it('is deleted with its conversation', function () {
    $message = Message::factory()->create();

    $message->conversation->delete();

    expect(Message::query()->count())->toBe(0);
});

it('defaults to the text kind without media', function () {
    $message = Message::factory()->create();

    $fresh = Message::query()->findOrFail($message->id);

    expect($fresh->kind)->toBe(MessageKind::Text)
        ->and($fresh->wamid)->toBeNull()
        ->and($fresh->meta)->toBeNull()
        ->and($fresh->hasMedia())->toBeFalse()
        ->and($fresh->isTranscribing())->toBeFalse()
        ->and($fresh->mediaId())->toBeNull()
        ->and($fresh->mediaUrl())->toBeNull();
});

it('knows an audio message that is still being transcribed', function () {
    $message = Message::factory()->audio('media-123')->create();

    expect($message->kind)->toBe(MessageKind::Audio)
        ->and($message->body)->toBe('Transcrevendo…')
        ->and($message->mediaId())->toBe('media-123')
        ->and($message->isTranscribing())->toBeTrue()
        ->and($message->transcriptionStatus())->toBe(Message::TRANSCRIPTION_PENDING)
        ->and(MessageKind::Audio->downloadsMedia())->toBeTrue()
        ->and(MessageKind::Sticker->downloadsMedia())->toBeFalse()
        ->and(MessageKind::Audio->label())->toBe('Áudio');
});

it('builds a temporary url for stored media', function () {
    Storage::fake('s3')->buildTemporaryUrlsUsing(
        fn (string $path, DateTimeInterface $expiration, array $options): string => "https://s3.test/{$path}",
    );
    $message = Message::factory()->image()->stored('whatsapp/1/foto.jpg', 'image/jpeg')->create();

    expect($message->hasMedia())->toBeTrue()
        ->and($message->mediaUrl())->toBe('https://s3.test/whatsapp/1/foto.jpg');
});

it('rejects duplicated wamids', function () {
    Message::factory()->withWamid('wamid.abc')->create();

    Message::factory()->withWamid('wamid.abc')->create();
})->throws(UniqueConstraintViolationException::class);

it('reaches the conversation of a simulation', function () {
    $simulated = Conversation::factory()->simulation()->create();
    $message = Message::factory()->for($simulated)->create();

    expect(Message::query()->findOrFail($message->id)->conversation?->id)->toBe($simulated->id);
});

it('keeps a team note a team note when its author is deleted', function () {
    $user = User::factory()->create();
    $conversation = Conversation::factory()->create();
    $note = app(AddConversationNote::class)->handle($conversation, $user, 'Nota');

    $user->delete();
    $note->refresh();

    expect($note->user_id)->toBeNull()
        ->and($note->isTeamNote())->toBeTrue()
        ->and($note->isTransferNote())->toBeFalse()
        ->and($note->noteLook())->toBe('team');
});

it('looks at a transfer note and at a note of the ai', function () {
    $transfer = Message::factory()->note()->create(['meta' => ['note' => Message::NOTE_TRANSFER]]);
    $ai = Message::factory()->note()->create(['meta' => null]);
    $inbound = Message::factory()->create();

    expect($transfer->isTransferNote())->toBeTrue()
        ->and($transfer->isTeamNote())->toBeTrue()
        ->and($transfer->noteLook())->toBe('transfer')
        ->and($ai->isTeamNote())->toBeFalse()
        ->and($ai->noteLook())->toBe('ai')
        ->and($inbound->noteLook())->toBeNull();
});

it('looks at an email alert note as its own kind, not a team note', function () {
    $alert = Message::factory()->note()->create(['meta' => ['note' => Message::NOTE_EMAIL_ALERT]]);

    expect($alert->isEmailAlertNote())->toBeTrue()
        ->and($alert->isTeamNote())->toBeFalse()
        ->and($alert->noteLook())->toBe('email_alert');
});

it('looks at a phone alert note as its own kind, an alert, not a team note', function () {
    $alert = Message::factory()->note()->create(['meta' => ['note' => Message::NOTE_PHONE_ALERT]]);

    expect($alert->isPhoneAlertNote())->toBeTrue()
        ->and($alert->isAlertNote())->toBeTrue()
        ->and($alert->isEmailAlertNote())->toBeFalse()
        ->and($alert->isTeamNote())->toBeFalse()
        ->and($alert->noteLook())->toBe('phone_alert');
});
