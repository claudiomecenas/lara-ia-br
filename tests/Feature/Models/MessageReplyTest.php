<?php

use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

it('points to the message it replies to', function () {
    $quoted = Message::factory()->withWamid('wamid.quoted')->create();
    $reply = Message::factory()->create([
        'conversation_id' => $quoted->conversation_id,
        'reply_to_message_id' => $quoted->id,
    ]);

    expect($reply->replyTo->is($quoted))->toBeTrue();
});

it('forgets the reference when the quoted message is deleted', function () {
    $quoted = Message::factory()->withWamid('wamid.quoted')->create();
    $reply = Message::factory()->create([
        'conversation_id' => $quoted->conversation_id,
        'reply_to_message_id' => $quoted->id,
    ]);

    $quoted->delete();

    expect($reply->fresh()->reply_to_message_id)->toBeNull();
});

it('is quotable only when it is a real chat message with a wamid', function () {
    $user = User::factory()->create();

    expect(Message::factory()->withWamid('w1')->make()->isQuotable())->toBeTrue()
        ->and(Message::factory()->outbound($user)->withWamid('w2')->make()->isQuotable())->toBeTrue()
        ->and(Message::factory()->ai()->withWamid('w3')->make()->isQuotable())->toBeTrue()
        ->and(Message::factory()->make()->isQuotable())->toBeFalse()
        ->and(Message::factory()->note()->withWamid('w4')->make()->isQuotable())->toBeFalse()
        ->and(Message::factory()->event()->withWamid('w5')->make()->isQuotable())->toBeFalse();
});

it('indexes the reply reference column', function () {
    expect(Schema::hasIndex('messages', ['reply_to_message_id']))->toBeTrue();
});
