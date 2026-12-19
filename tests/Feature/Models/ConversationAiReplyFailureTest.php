<?php

use App\Actions\Atendimento\HandOffFromAi;
use App\Actions\Atendimento\MoveConversation;
use App\Actions\Atendimento\RecordAiMessage;
use App\Actions\Atendimento\RecordInboundMessage;
use App\Actions\Atendimento\TakeOverFromAi;
use App\Models\ClosingReason;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    CarbonImmutable::setTestNow('2026-11-23 12:00:00');
    config(['services.bela.reply_alert_minutes' => 5]);
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->atendimento = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    $this->waiting = fn (int $minutes, array $attributes = []) => Conversation::factory()
        ->for($this->sdr)
        ->awaitingReplySince(now()->subMinutes($minutes))
        ->create($attributes);
});

afterEach(fn () => CarbonImmutable::setTestNow());

describe('the scope of conversations the Bela left waiting', function () {
    it('takes a conversation with the Bela waiting longer than the limit', function () {
        $late = ($this->waiting)(6);
        ($this->waiting)(4);

        expect(Conversation::query()->awaitingAiReplyTooLong()->pluck('id')->all())->toBe([$late->id]);
    });

    it('leaves out what is not a failure to warn about', function () {
        ($this->waiting)(25 * 60);
        ($this->waiting)(6, ['ai_reply_failed_at' => now()->subMinute()]);
        ($this->waiting)(6, ['ai_reply_requested_at' => now()->subMinutes(3)]);
        Conversation::factory()->for($this->sdr)->closed()->awaitingReplySince(now()->subMinutes(6))->create();
        Conversation::factory()->for($this->atendimento)->awaitingReplySince(now()->subMinutes(6))->create();
        Conversation::factory()->for($this->sdr)->simulation()->awaitingReplySince(now()->subMinutes(6))->create();
        Conversation::factory()->for($this->sdr)->create();

        expect(Conversation::query()->awaitingAiReplyTooLong()->count())->toBe(0);
    });

    it('takes again a conversation whose reply request got no answer within the limit', function () {
        $requested = ($this->waiting)(20, ['ai_reply_requested_at' => now()->subMinutes(6)]);

        expect(Conversation::query()->awaitingAiReplyTooLong()->pluck('id')->all())->toBe([$requested->id]);
    });

    it('follows the configured limit', function () {
        config(['services.bela.reply_alert_minutes' => 30]);
        ($this->waiting)(20);
        $late = ($this->waiting)(31);

        expect(Conversation::query()->awaitingAiReplyTooLong()->pluck('id')->all())->toBe([$late->id]);
    });
});

describe('the mark goes away', function () {
    beforeEach(function () {
        $this->marked = Conversation::factory()->for($this->sdr)->withWindowOpen()
            ->awaitingReplySince(now()->subMinutes(10))->aiReplyFailed()->create();
    });

    it('when the Bela answers', function () {
        app(RecordAiMessage::class)->handle($this->marked, 'Olá!', 'Bela');

        expect($this->marked->fresh()->ai_reply_failed_at)->toBeNull();
    });

    it('when the team takes the conversation', function () {
        app(TakeOverFromAi::class)->handle($this->marked, User::factory()->create());

        expect($this->marked->fresh()->ai_reply_failed_at)->toBeNull();
    });

    it('when the conversation moves to a stage of the team', function () {
        app(MoveConversation::class)->handle($this->marked, $this->atendimento, 0);

        expect($this->marked->fresh()->ai_reply_failed_at)->toBeNull();
    });

    it('when the conversation closes', function () {
        $this->marked->forceFill(['closed_at' => now(), 'closing_reason_id' => ClosingReason::factory()->create()->id, 'summary' => 'x'])->save();

        expect($this->marked->fresh()->ai_reply_failed_at)->toBeNull();
    });

    it('when the Bela hands it off to the team', function () {
        app(HandOffFromAi::class)->handle($this->marked, 'Lead pediu atendente', 'Bela');

        expect($this->marked->fresh()->ai_reply_failed_at)->toBeNull();
    });

    it('but stays when the lead writes again', function () {
        app(RecordInboundMessage::class)->handle($this->marked, 'Alô?');

        expect($this->marked->fresh()->hasAiReplyFailure())->toBeTrue();
    });
});
