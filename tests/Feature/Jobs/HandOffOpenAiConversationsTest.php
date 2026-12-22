<?php

use App\Enums\AiStopReason;
use App\Enums\MessageType;
use App\Jobs\HandOffOpenAiConversations;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    useAiConfiguration(['name' => 'Lia Inventada']);
    $this->sdr = Stage::factory()->handledByAi()->create(['position' => 0]);
    Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    $this->chosen = Stage::factory()->create(['name' => 'FOLLOW UP', 'position' => 2]);
    useAiConfiguration(['handoffStageId' => $this->chosen->id]);
    turnAiOff();
    $this->run = fn (AiStopReason $reason) => app()->call([new HandOffOpenAiConversations($reason), 'handle']);

    $this->logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event): void {
        $this->logged[] = [$event->message, $event->context];
    });
});

it('hands every open conversation off to the destination stage, with the fixed note', function (AiStopReason $reason) {
    $conversations = Conversation::factory()->for($this->sdr)->count(3)->create();
    $simulation = Conversation::factory()->for($this->sdr)->simulation()->create();

    ($this->run)($reason);

    foreach ($conversations as $conversation) {
        $conversation->refresh();
        $note = Message::query()->where('conversation_id', $conversation->id)->where('type', MessageType::Note)->sole();

        expect($conversation->stage_id)->toBe($this->chosen->id)
            ->and($conversation->isOpen())->toBeTrue()
            ->and($conversation->assigned_user_id)->toBeNull()
            ->and($note->body)->toBe($reason->note())
            ->and($note->sender_name)->toBe('Lia Inventada');
    }

    $simulation = Conversation::withSimulations()->findOrFail($simulation->id);

    expect($simulation->isOpen())->toBeTrue()
        ->and($simulation->stage_id)->toBe($this->sdr->id)
        ->and($this->logged)->toBe([]);
})->with(AiStopReason::cases());

it('hands nothing off when the AI answers again by the time the job runs', function (AiStopReason $reason) {
    $conversation = Conversation::factory()->for($this->sdr)->create();
    turnAiOn();

    ($this->run)($reason);

    expect($conversation->refresh()->stage_id)->toBe($this->sdr->id)
        ->and(Message::query()->where('conversation_id', $conversation->id)->where('type', MessageType::Note)->exists())->toBeFalse();
})->with(AiStopReason::cases());

it('says why the AI stopped in a note of its own for each reason', function () {
    expect(AiStopReason::Disabled->note())->toContain('desligada')
        ->and(AiStopReason::MonthlyCapReached->note())->toContain('teto mensal');
});

it('leaves alone a conversation closed before the job runs', function () {
    [$first, $closed, $last] = Conversation::factory()->for($this->sdr)->count(3)->create();
    $closed->forceFill(['closed_at' => now()])->save();

    ($this->run)(AiStopReason::Disabled);

    expect($first->refresh()->stage_id)->toBe($this->chosen->id)
        ->and($last->refresh()->stage_id)->toBe($this->chosen->id)
        ->and($closed->refresh()->stage_id)->toBe($this->sdr->id)
        ->and($closed->messages()->count())->toBe(0);
});

it('logs the id of a conversation closed before its turn and hands off the others', function () {
    [$first, $closed, $last] = Conversation::factory()->for($this->sdr)->count(3)->create();

    // Someone of the team closes the second one while the first one is being handed off.
    Message::created(function (Message $message) use ($first, $closed): void {
        if ($message->conversation_id === $first->id && $message->type === MessageType::Note) {
            Conversation::query()->whereKey($closed->id)->update(['closed_at' => now()]);
        }
    });

    ($this->run)(AiStopReason::Disabled);

    expect($first->refresh()->stage_id)->toBe($this->chosen->id)
        ->and($last->refresh()->stage_id)->toBe($this->chosen->id)
        ->and($closed->refresh()->stage_id)->toBe($this->sdr->id)
        ->and($this->logged)->toHaveCount(1)
        ->and($this->logged[0][0])->toBe(HandOffOpenAiConversations::FAILURE_LOG)
        ->and($this->logged[0][1]['conversation_id'])->toBe($closed->id);
});
