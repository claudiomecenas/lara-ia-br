<?php

use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;

beforeEach(function () {
    $this->a = Stage::factory()->create();
    $this->b = Stage::factory()->create();
    $this->c = Stage::factory()->create();
    User::factory()->create()->stages()->attach($this->b);

    $this->inA = Conversation::factory()->for($this->a)->create();
    $this->inB = Conversation::factory()->for($this->b)->create();
    $this->inC = Conversation::factory()->for($this->c)->create();
});

function pendingIdsFor(User $user): array
{
    return Conversation::query()->pendingFor($user->fresh())->pluck('id')->sort()->values()->all();
}

it('a user without stages sees every pending conversation', function () {
    $user = User::factory()->create();

    expect(pendingIdsFor($user))->toBe(collect([$this->inA, $this->inB, $this->inC])->pluck('id')->sort()->values()->all());
});

it('a user of stage A sees its pending and those of stages nobody is linked to', function () {
    $user = User::factory()->create();
    $user->stages()->attach($this->a);

    expect(pendingIdsFor($user))->toBe(collect([$this->inA, $this->inC])->pluck('id')->sort()->values()->all());
});

it('when the last person of a stage is deleted its pending show to everyone again', function () {
    $user = User::factory()->create();
    $user->stages()->attach($this->a);
    expect(pendingIdsFor($user))->not->toContain($this->inB->id);

    $this->b->users()->first()->delete();

    expect(pendingIdsFor($user))->toContain($this->inB->id);
});

it('assigned, closed and AI conversations never enter', function () {
    $user = User::factory()->create();
    $user->stages()->attach($this->a);
    Conversation::factory()->for($this->a)->assignedTo(User::factory()->create())->create();
    Conversation::factory()->for($this->a)->closed()->create();
    Conversation::factory()->for(Stage::factory()->handledByAi())->create();

    expect(pendingIdsFor($user))->toBe(collect([$this->inA, $this->inC])->pluck('id')->sort()->values()->all());
});
