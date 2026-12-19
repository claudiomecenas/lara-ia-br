<?php

use App\Actions\Atendimento\HandOffFromAi;
use App\Actions\Atendimento\RecordAiMessage;
use App\Actions\Atendimento\RecordInboundMessage;
use App\Actions\Atendimento\SendAgentMessage;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use App\Support\AwaitingReplyBackfill;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    CarbonImmutable::setTestNow('2026-11-13 12:00:00');
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->atendimento = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    $this->user = User::factory()->create();
    $this->conversation = Conversation::factory()->for($this->atendimento)->assignedTo($this->user)->create();
    $this->inbound = fn (?Conversation $conversation = null) => app(RecordInboundMessage::class)->handle($conversation ?? $this->conversation, 'Oi');
    $this->at = fn (string $time) => CarbonImmutable::setTestNow("2026-11-13 {$time}");
});

afterEach(fn () => CarbonImmutable::setTestNow());

describe('as messages arrive', function () {
    it('marks the wait on a message of the client and keeps the first one', function () {
        ($this->at)('12:00:00');
        ($this->inbound)();
        ($this->at)('12:05:00');
        ($this->inbound)();

        expect($this->conversation->fresh()->awaiting_reply_since?->toDateTimeString())->toBe('2026-11-13 12:00:00');
    });

    it('clears the wait on a reply of the team', function () {
        ($this->inbound)();
        app(SendAgentMessage::class)->handle($this->conversation, $this->user, 'Olá!');

        expect($this->conversation->fresh()->awaiting_reply_since)->toBeNull();
    });

    it('clears the wait on a reply of the ai', function () {
        $withAi = Conversation::factory()->for($this->sdr)->create();
        ($this->inbound)($withAi);
        app(RecordAiMessage::class)->handle($withAi, 'Olá, aqui é a Bela', 'Bela');

        expect($withAi->fresh()->awaiting_reply_since)->toBeNull();
    });

    it('ignores notes and events', function () {
        ($this->inbound)();
        $message = Message::factory()->for($this->conversation)->create(['type' => 'note']);
        $this->conversation->fresh()->recordActivity($message);
        $event = Message::factory()->for($this->conversation)->create(['type' => 'event']);
        $this->conversation->fresh()->recordActivity($event);

        expect($this->conversation->fresh()->awaiting_reply_since?->toDateTimeString())->toBe('2026-11-13 12:00:00');
    });

    it('keeps the time when the media of the same message is processed later', function () {
        $message = ($this->inbound)();
        ($this->at)('12:10:00');
        $this->conversation->fresh()->recordActivity($message->fresh());

        expect($this->conversation->fresh()->awaiting_reply_since?->toDateTimeString())->toBe('2026-11-13 12:00:00');
    });

    it('leaves a conversation handed off by the ai waiting for the team, even after the last message of the ai', function () {
        $withAi = Conversation::factory()->for($this->sdr)->create();
        ($this->inbound)($withAi);
        ($this->at)('12:02:00');
        app(RecordAiMessage::class)->handle($withAi, 'Vou te passar para a equipe', 'Bela');
        ($this->at)('12:03:00');
        app(HandOffFromAi::class)->handle($withAi, 'Resumo', 'Bela');

        expect($withAi->fresh()->awaiting_reply_since?->toDateTimeString())->toBe('2026-11-13 12:03:00');
    });
});

describe('filling the conversations that already exist', function () {
    beforeEach(function () {
        $this->message = fn (Conversation $conversation, string $type, string $at): Message => Message::factory()
            ->for($conversation)->create(['type' => $type, 'created_at' => "2026-11-13 {$at}"]);
    });

    it('takes the first message of the client after the last reply', function () {
        ($this->message)($this->conversation, 'inbound', '08:00:00');
        ($this->message)($this->conversation, 'outbound', '09:00:00');
        ($this->message)($this->conversation, 'inbound', '10:00:00');
        ($this->message)($this->conversation, 'note', '10:30:00');
        ($this->message)($this->conversation, 'inbound', '11:00:00');

        expect(AwaitingReplyBackfill::run())->toBe(1)
            ->and($this->conversation->fresh()->awaiting_reply_since?->toDateTimeString())->toBe('2026-11-13 10:00:00');
    });

    it('breaks a tie in the same second by the order the messages were stored', function () {
        ($this->message)($this->conversation, 'outbound', '09:00:00');
        ($this->message)($this->conversation, 'inbound', '09:00:00');

        AwaitingReplyBackfill::run();

        expect($this->conversation->fresh()->awaiting_reply_since?->toDateTimeString())->toBe('2026-11-13 09:00:00');
    });

    it('leaves answered conversations without a wait', function () {
        $this->conversation->forceFill(['awaiting_reply_since' => now()])->save();
        ($this->message)($this->conversation, 'inbound', '08:00:00');
        ($this->message)($this->conversation, 'ai', '08:01:00');

        AwaitingReplyBackfill::run();

        expect($this->conversation->fresh()->awaiting_reply_since)->toBeNull();
    });

    it('counts every message of the client when nobody answered', function () {
        ($this->message)($this->conversation, 'inbound', '07:00:00');
        ($this->message)($this->conversation, 'inbound', '08:00:00');

        AwaitingReplyBackfill::run();

        expect($this->conversation->fresh()->awaiting_reply_since?->toDateTimeString())->toBe('2026-11-13 07:00:00');
    });

    it('marks a conversation handed off by the ai and not answered by the team since', function () {
        $this->conversation->forceFill(['assigned_user_id' => null, 'handed_off_at' => '2026-11-13 09:05:00'])->save();
        ($this->message)($this->conversation, 'inbound', '09:00:00');
        ($this->message)($this->conversation, 'ai', '09:04:00');
        $answered = Conversation::factory()->for($this->atendimento)->create(['handed_off_at' => '2026-11-13 09:05:00']);
        ($this->message)($answered, 'outbound', '09:30:00');

        AwaitingReplyBackfill::run();

        expect($this->conversation->fresh()->awaiting_reply_since?->toDateTimeString())->toBe('2026-11-13 09:05:00')
            ->and($answered->fresh()->awaiting_reply_since)->toBeNull();
    });

    it('fills a single conversation when asked', function () {
        $other = Conversation::factory()->for($this->atendimento)->create();
        ($this->message)($this->conversation, 'inbound', '08:00:00');
        ($this->message)($other, 'inbound', '08:00:00');

        expect(AwaitingReplyBackfill::run($this->conversation->id))->toBe(1)
            ->and($other->fresh()->awaiting_reply_since)->toBeNull();
    });

    it('leaves closed, simulated and legacy conversations alone', function () {
        $closed = Conversation::factory()->closed()->create();
        $simulated = Conversation::factory()->simulation()->for(Contact::factory()->simulation())->create();
        $legacy = Conversation::factory()->legacy()->create();

        foreach ([$closed, $simulated, $legacy] as $conversation) {
            ($this->message)($conversation, 'inbound', '08:00:00');
        }

        AwaitingReplyBackfill::run();

        foreach ([$closed, $simulated, $legacy] as $conversation) {
            expect(Conversation::query()->withoutGlobalScopes()->findOrFail($conversation->id)->awaiting_reply_since)->toBeNull();
        }
    });
});
