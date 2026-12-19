<?php

use App\Actions\Atendimento\SetStageSort;
use App\Enums\StageSort;
use App\Models\Stage;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->stage = Stage::factory()->create();
    $this->other = Stage::factory()->create();
});

it('starts every stage waiting for a reply', function () {
    expect($this->user->stageSort($this->stage))->toBe(StageSort::Awaiting)
        ->and($this->user->stageSort($this->stage->id))->toBe(StageSort::Awaiting);
});

it('stores the choice per stage', function () {
    app(SetStageSort::class)->handle($this->user, $this->stage, StageSort::Recent);
    app(SetStageSort::class)->handle($this->user, $this->other, StageSort::Manual);

    $user = $this->user->fresh();

    expect($user->stageSort($this->stage))->toBe(StageSort::Recent)
        ->and($user->stageSort($this->other))->toBe(StageSort::Manual);
});

it('goes back to the default by removing the key', function () {
    app(SetStageSort::class)->handle($this->user, $this->stage, StageSort::Recent);
    app(SetStageSort::class)->handle($this->user, $this->stage, StageSort::Awaiting);

    expect($this->user->fresh()->stage_sorts)->toBeNull();
});

it('leaves other users and other stages alone', function () {
    $colleague = User::factory()->create();
    app(SetStageSort::class)->handle($colleague, $this->stage, StageSort::Manual);
    app(SetStageSort::class)->handle($this->user, $this->stage, StageSort::Recent);

    expect($colleague->fresh()->stageSort($this->stage))->toBe(StageSort::Manual)
        ->and($this->user->fresh()->stageSort($this->other))->toBe(StageSort::Awaiting);
});

it('falls back to the default on an unknown value', function () {
    $this->user->forceFill(['stage_sorts' => [$this->stage->id => 'bogus']])->save();

    expect($this->user->fresh()->stageSort($this->stage))->toBe(StageSort::Awaiting);
});

it('labels the orders in the order of the picker', function () {
    expect(StageSort::options())->toBe(['awaiting' => 'Espera por resposta', 'recent' => 'Mais recentes', 'manual' => 'Manual']);
});
