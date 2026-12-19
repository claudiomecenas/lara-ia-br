<?php

use App\Actions\Atendimento\MoveConversation;
use App\Models\Conversation;
use App\Models\Stage;

/**
 * @return list<int>
 */
function openIdsIn(Stage $stage): array
{
    return Conversation::query()->open()->where('stage_id', $stage->id)->ordered()->pluck('id')->all();
}

/**
 * @return list<int>
 */
function positionsIn(Stage $stage): array
{
    return Conversation::query()->open()->where('stage_id', $stage->id)->ordered()->pluck('position')->all();
}

it('moves a conversation to another stage at the given position and resequences both', function () {
    $source = Stage::factory()->create();
    $target = Stage::factory()->create();
    [$a, $b, $c] = Conversation::factory()->for($source)->count(3)->create();
    [$x, $y] = Conversation::factory()->for($target)->count(2)->create();

    app(MoveConversation::class)->handle($b, $target, 1);

    expect(openIdsIn($source))->toBe([$a->id, $c->id])
        ->and(positionsIn($source))->toBe([0, 1])
        ->and(openIdsIn($target))->toBe([$x->id, $b->id, $y->id])
        ->and(positionsIn($target))->toBe([0, 1, 2])
        ->and($b->refresh()->stage_id)->toBe($target->id);
});

it('reorders within the same stage', function () {
    $stage = Stage::factory()->create();
    [$a, $b, $c] = Conversation::factory()->for($stage)->count(3)->create();

    app(MoveConversation::class)->handle($c, $stage, 0);

    expect(openIdsIn($stage))->toBe([$c->id, $a->id, $b->id])
        ->and(positionsIn($stage))->toBe([0, 1, 2]);
});

it('clamps a position beyond the end to the last slot', function () {
    $source = Stage::factory()->create();
    $target = Stage::factory()->create();
    $moved = Conversation::factory()->for($source)->create();
    [$x, $y] = Conversation::factory()->for($target)->count(2)->create();

    app(MoveConversation::class)->handle($moved, $target, 99);

    expect(openIdsIn($target))->toBe([$x->id, $y->id, $moved->id])
        ->and(positionsIn($target))->toBe([0, 1, 2]);
});

it('ignores closed conversations in the sequence', function () {
    $stage = Stage::factory()->create();
    $closed = Conversation::factory()->for($stage)->closed()->create(['position' => 0]);
    $open = Conversation::factory()->for($stage)->create(['position' => 1]);
    $target = Stage::factory()->create();

    app(MoveConversation::class)->handle($open, $target, 0);

    expect($closed->refresh()->stage_id)->toBe($stage->id)
        ->and(openIdsIn($target))->toBe([$open->id]);
});

it('does nothing when the conversation is closed', function () {
    $source = Stage::factory()->create();
    $target = Stage::factory()->create();
    $closed = Conversation::factory()->for($source)->closed()->create();

    app(MoveConversation::class)->handle($closed, $target, 0);

    expect($closed->refresh()->stage_id)->toBe($source->id);
});
