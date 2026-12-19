<?php

use App\Actions\Atendimento\SetBoardSettings;
use App\Enums\BoardView;
use App\Enums\StageSort;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
});

it('defaults to the stages view and the awaiting order with a null column', function () {
    $user = $this->user->fresh();

    expect($user->board_settings)->toBeNull()
        ->and($user->boardView())->toBe(BoardView::Stages)
        ->and($user->teamSort())->toBe(StageSort::Awaiting);
});

it('stores the view without touching the order', function () {
    app(SetBoardSettings::class)->handle($this->user, teamSort: StageSort::Recent);
    app(SetBoardSettings::class)->handle($this->user, view: BoardView::Team);

    $user = $this->user->fresh();

    expect($user->boardView())->toBe(BoardView::Team)
        ->and($user->teamSort())->toBe(StageSort::Recent);
});

it('stores the order without touching the view', function () {
    app(SetBoardSettings::class)->handle($this->user, view: BoardView::Team);
    app(SetBoardSettings::class)->handle($this->user, teamSort: StageSort::Recent);

    $user = $this->user->fresh();

    expect($user->boardView())->toBe(BoardView::Team)
        ->and($user->teamSort())->toBe(StageSort::Recent);
});

it('goes back to the defaults by removing the keys', function () {
    app(SetBoardSettings::class)->handle($this->user, BoardView::Team, StageSort::Recent);

    app(SetBoardSettings::class)->handle($this->user, teamSort: StageSort::Awaiting);
    expect($this->user->fresh()->board_settings)->toBe(['view' => 'team']);

    app(SetBoardSettings::class)->handle($this->user, view: BoardView::Stages);
    expect($this->user->fresh()->board_settings)->toBeNull();
});

it('rejects the manual order for the team view', function () {
    app(SetBoardSettings::class)->handle($this->user, teamSort: StageSort::Manual);
})->throws(InvalidArgumentException::class);

it('falls back to the defaults on unknown values', function () {
    $this->user->forceFill(['board_settings' => ['view' => 'bogus', 'team_sort' => 'manual']])->save();

    $user = $this->user->fresh();

    expect($user->boardView())->toBe(BoardView::Stages)
        ->and($user->teamSort())->toBe(StageSort::Awaiting);
});

it('labels the views', function () {
    expect(BoardView::Stages->label())->toBe('Por etapas')
        ->and(BoardView::Team->label())->toBe('Por time');
});
