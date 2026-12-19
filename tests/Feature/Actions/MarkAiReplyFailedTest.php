<?php

use App\Actions\Atendimento\MarkAiReplyFailed;
use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Stage;
use Carbon\CarbonImmutable;

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-11-23 12:00:00');
    config(['services.bela.reply_alert_minutes' => 5, 'services.n8n.ai_name' => 'Bela']);
    $this->sdr = Stage::factory()->handledByAi()->create();
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('marks the conversation and records the event', function () {
    $conversation = Conversation::factory()->for($this->sdr)->awaitingReplySince(now()->subMinutes(7))->create();

    expect(app(MarkAiReplyFailed::class)->handle($conversation))->toBeTrue();

    $conversation->refresh();
    expect($conversation->ai_reply_failed_at?->toDateTimeString())->toBe('2026-11-23 12:00:00')
        ->and($conversation->messages()->where('type', MessageType::Event)->value('body'))
        ->toBe('A Bela não respondeu ao lead há mais de 5 minutos');
});

it('does not mark what no longer applies', function (string $case) {
    $factory = Conversation::factory()->awaitingReplySince(now()->subMinutes(7));
    $conversation = match ($case) {
        'closed' => $factory->for($this->sdr)->closed()->create(),
        'with the team' => $factory->create(),
        'not waiting' => Conversation::factory()->for($this->sdr)->create(),
        'already marked' => $factory->for($this->sdr)->aiReplyFailed(now()->subMinute())->create(),
    };

    expect(app(MarkAiReplyFailed::class)->handle($conversation))->toBeFalse()
        ->and($conversation->messages()->where('type', MessageType::Event)->exists())->toBeFalse();
})->with(['closed', 'with the team', 'not waiting', 'already marked']);
