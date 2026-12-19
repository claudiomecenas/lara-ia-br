<?php

use App\Actions\Atendimento\ReorderStageConversations;
use App\Events\ConversationChanged;
use App\Filament\Pages\Atendimento;
use App\Models\Conversation;
use App\Models\Stage;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->stage = Stage::factory()->create();
    [$this->a, $this->b, $this->c] = collect([0, 1, 2])
        ->map(fn (int $position): Conversation => Conversation::factory()->for($this->stage)->create(['position' => $position]))
        ->all();
    $this->positions = fn (): array => Conversation::query()->where('stage_id', $this->stage->id)->open()->ordered()->pluck('id')->all();
});

it('stores the order given', function () {
    app(ReorderStageConversations::class)->handle($this->stage, [$this->c->id, $this->a->id, $this->b->id]);

    expect(($this->positions)())->toBe([$this->c->id, $this->a->id, $this->b->id])
        ->and($this->c->fresh()->position)->toBe(0);
});

it('ignores ids of another stage and closed conversations, keeping the missing ones at the end', function () {
    $elsewhere = Conversation::factory()->create();
    $closed = Conversation::factory()->for($this->stage)->closed()->create(['position' => 9]);

    app(ReorderStageConversations::class)->handle($this->stage, [$elsewhere->id, $this->c->id, $closed->id]);

    expect(($this->positions)())->toBe([$this->c->id, $this->a->id, $this->b->id])
        ->and($elsewhere->fresh()->stage_id)->not->toBe($this->stage->id)
        ->and($closed->fresh()->position)->toBe(9);
});

it('tells the boards once, however many cards moved', function () {
    Event::fake([ConversationChanged::class]);

    app(ReorderStageConversations::class)->handle($this->stage, [$this->c->id, $this->b->id, $this->a->id]);

    Event::assertDispatchedTimes(ConversationChanged::class, 1);
});

it('tells nobody when nothing moved', function () {
    Event::fake([ConversationChanged::class]);

    app(ReorderStageConversations::class)->handle($this->stage, [$this->a->id, $this->b->id, $this->c->id]);

    Event::assertNotDispatched(ConversationChanged::class);
});

it('stores the whole column merged from a drag with the person filter on', function () {
    $d = Conversation::factory()->for($this->stage)->create(['position' => 3]);

    // B and D hidden by the filter; C dropped before A.
    app(ReorderStageConversations::class)->handle($this->stage, Atendimento::mergeHidden(
        [$this->a->id, $this->b->id, $this->c->id, $d->id],
        [$this->c->id, $this->a->id],
    ));

    expect(($this->positions)())->toBe([$this->c->id, $this->a->id, $this->b->id, $d->id]);
});
