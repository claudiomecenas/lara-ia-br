<?php

use App\Actions\Ai\TurnAiOff;
use App\Enums\AiStopReason;
use App\Jobs\HandOffOpenAiConversations;
use App\Models\Conversation;
use App\Models\Stage;
use App\Support\TenantSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    turnAiOn();
    $this->sdr = Stage::factory()->handledByAi()->create();
});

it('turns the AI off, counts the open conversations with the AI and queues their handoff once', function () {
    Queue::fake();
    Conversation::factory()->for($this->sdr)->count(3)->create();
    Conversation::factory()->for($this->sdr)->simulation()->create();
    Conversation::factory()->for($this->sdr)->closed()->create();
    Conversation::factory()->for(Stage::factory()->create())->create();

    expect(app(TurnAiOff::class)->handle())->toBe(3)
        ->and(TenantSettings::aiConfiguration()->enabled)->toBeFalse();

    Queue::assertPushed(HandOffOpenAiConversations::class, 1);
    Queue::assertPushedOn('default', HandOffOpenAiConversations::class, fn (HandOffOpenAiConversations $job): bool => $job->reason === AiStopReason::Disabled);
});

it('hands the conversations off only after the change is in the database', function () {
    Stage::factory()->create();
    $conversation = Conversation::factory()->for($this->sdr)->create();

    DB::beginTransaction();
    app(TurnAiOff::class)->handle();
    expect($conversation->refresh()->isHandledByAi())->toBeTrue();
    DB::rollBack();

    expect($conversation->refresh()->isHandledByAi())->toBeTrue()
        ->and(TenantSettings::aiConfiguration()->enabled)->toBeTrue();

    expect(app(TurnAiOff::class)->handle())->toBe(1)
        ->and($conversation->refresh()->isHandledByAi())->toBeFalse();
});
