<?php

use App\Actions\Atendimento\MarkAiClosureReviewed;
use App\Events\ConversationChanged;
use App\Models\Conversation;
use App\Support\AiClosureCounter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;

it('marks the closure as reviewed once and dispatches the realtime event', function () {
    $conversation = Conversation::factory()->closedByAi()->create();
    Event::fake([ConversationChanged::class]);

    app(MarkAiClosureReviewed::class)->handle($conversation);

    expect($conversation->fresh()->ai_closure_reviewed_at)->not->toBeNull();
    Event::assertDispatched(ConversationChanged::class);
});

it('does not write again on the second call', function () {
    $conversation = Conversation::factory()->closedByAi()->create();
    CarbonImmutable::setTestNow('2026-10-19 10:00:00');
    app(MarkAiClosureReviewed::class)->handle($conversation);
    $updatedAt = $conversation->fresh()->updated_at;

    CarbonImmutable::setTestNow('2026-10-19 11:00:00');
    app(MarkAiClosureReviewed::class)->handle($conversation);
    CarbonImmutable::setTestNow();

    expect($conversation->fresh()->updated_at->equalTo($updatedAt))->toBeTrue();
});

it('leaves human-closed and open conversations alone', function () {
    $human = Conversation::factory()->closed()->create();
    $open = Conversation::factory()->create();
    Event::fake([ConversationChanged::class]);

    app(MarkAiClosureReviewed::class)->handle($human);
    app(MarkAiClosureReviewed::class)->handle($open);

    expect($human->fresh()->ai_closure_reviewed_at)->toBeNull()
        ->and($open->fresh()->ai_closure_reviewed_at)->toBeNull();
    Event::assertNotDispatched(ConversationChanged::class);
});

it('counts only pending ai closures and drops one after review', function () {
    $first = Conversation::factory()->closedByAi()->create();
    Conversation::factory()->closedByAi()->create();
    Conversation::factory()->closed()->create();

    expect(AiClosureCounter::count())->toBe(2);

    app(MarkAiClosureReviewed::class)->handle($first);

    expect(AiClosureCounter::count())->toBe(1);
});
