<?php

use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Message;
use App\Support\MessageGroups;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->conversation = Conversation::factory()->create();
    $this->message = fn (MessageType $type, ?string $sender, string $at): Message => Message::factory()->for($this->conversation)->create([
        'type' => $type,
        'sender_name' => $sender,
        'created_at' => CarbonImmutable::parse($at),
    ]);
});

it('joins consecutive messages of the same author within ten minutes', function () {
    $a = ($this->message)(MessageType::Outbound, 'Felipe', '2026-11-20 17:00:00');
    $b = ($this->message)(MessageType::Outbound, 'Felipe', '2026-11-20 17:05:00');
    $c = ($this->message)(MessageType::Outbound, 'Felipe', '2026-11-20 17:15:00');

    expect(MessageGroups::of([$a, $b, $c]))->toBe([
        $a->id => ['first' => true, 'last' => false],
        $b->id => ['first' => false, 'last' => false],
        $c->id => ['first' => false, 'last' => true],
    ]);
});

it('breaks on another author, side or the AI', function () {
    $messages = [
        ($this->message)(MessageType::Outbound, 'Felipe', '2026-11-20 17:00:00'),
        ($this->message)(MessageType::Outbound, 'Aliah', '2026-11-20 17:01:00'),
        ($this->message)(MessageType::Ai, 'Zeta', '2026-11-20 17:02:00'),
        ($this->message)(MessageType::Inbound, null, '2026-11-20 17:03:00'),
    ];

    expect(array_values(MessageGroups::of($messages)))->each->toBe(['first' => true, 'last' => true]);
});

it('breaks on a gap longer than ten minutes', function () {
    $messages = [
        ($this->message)(MessageType::Inbound, null, '2026-11-20 17:00:00'),
        ($this->message)(MessageType::Inbound, null, '2026-11-20 17:11:00'),
    ];

    expect(array_values(MessageGroups::of($messages)))->each->toBe(['first' => true, 'last' => true]);
});

it('breaks across days in São Paulo time', function () {
    // 23:50 and 00:05 in São Paulo: the same UTC day, two local days.
    $messages = [
        ($this->message)(MessageType::Inbound, null, '2026-11-20 02:50:00'),
        ($this->message)(MessageType::Inbound, null, '2026-11-20 03:05:00'),
    ];

    expect(array_values(MessageGroups::of($messages)))->each->toBe(['first' => true, 'last' => true]);
});

it('breaks on an event or a note in between and leaves them alone', function (MessageType $between) {
    $messages = [
        ($this->message)(MessageType::Outbound, 'Felipe', '2026-11-20 17:00:00'),
        ($this->message)($between, 'Felipe', '2026-11-20 17:01:00'),
        ($this->message)(MessageType::Outbound, 'Felipe', '2026-11-20 17:02:00'),
    ];

    expect(array_values(MessageGroups::of($messages)))->each->toBe(['first' => true, 'last' => true]);
})->with([MessageType::Event, MessageType::Note]);
