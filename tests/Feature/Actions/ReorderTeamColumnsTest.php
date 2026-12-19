<?php

use App\Actions\Atendimento\ReorderTeamColumns;
use App\Events\StagesChanged;
use App\Models\User;
use App\Support\TeamBoardOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->ana = User::factory()->create(['name' => 'Ana Lima']);
    $this->bia = User::factory()->create(['name' => 'Bia Souza']);
    $this->caio = User::factory()->create(['name' => 'Caio Reis']);
    $this->davi = User::factory()->create(['name' => 'Davi Rocha']);
    $this->order = fn (): array => array_map(fn (string $key): string => match ($key) {
        TeamBoardOrder::UNASSIGNED => 'sem',
        TeamBoardOrder::AI => 'ia',
        default => User::query()->findOrFail((int) $key)->name,
    }, TeamBoardOrder::keys());
    $this->key = fn (User|string $column): string => $column instanceof User ? (string) $column->id : $column;
    $this->reorder = fn (User|string $column, User|string|null $before = null) => app(ReorderTeamColumns::class)
        ->handle(($this->key)($column), $before === null ? null : ($this->key)($before));
});

it('starts with the unassigned, the AI and then the people by name', function () {
    expect(($this->order)())->toBe(['sem', 'ia', 'Ana Lima', 'Bia Souza', 'Caio Reis', 'Davi Rocha']);
});

it('places a person right before another and gives every column a position', function () {
    ($this->reorder)($this->davi, $this->bia);

    expect(($this->order)())->toBe(['sem', 'ia', 'Ana Lima', 'Davi Rocha', 'Bia Souza', 'Caio Reis'])
        ->and(User::query()->whereNull('board_position')->exists())->toBeFalse()
        ->and(User::query()->orderBy('board_position')->pluck('board_position')->all())->toBe([2, 3, 4, 5])
        ->and(DB::table('team_board_columns')->orderBy('position')->pluck('position', 'key')->all())->toBe(['unassigned' => 0, 'ai' => 1]);
});

it('places a column first and last', function () {
    ($this->reorder)($this->caio, TeamBoardOrder::UNASSIGNED);
    expect(($this->order)())->toBe(['Caio Reis', 'sem', 'ia', 'Ana Lima', 'Bia Souza', 'Davi Rocha']);

    ($this->reorder)($this->caio);
    expect(($this->order)())->toBe(['sem', 'ia', 'Ana Lima', 'Bia Souza', 'Davi Rocha', 'Caio Reis']);
});

it('moves the column of the AI and the unassigned one like any other', function () {
    ($this->reorder)(TeamBoardOrder::AI);
    expect(($this->order)())->toBe(['sem', 'Ana Lima', 'Bia Souza', 'Caio Reis', 'Davi Rocha', 'ia']);

    ($this->reorder)(TeamBoardOrder::UNASSIGNED, $this->caio);
    expect(($this->order)())->toBe(['Ana Lima', 'Bia Souza', 'sem', 'Caio Reis', 'Davi Rocha', 'ia']);

    ($this->reorder)(TeamBoardOrder::AI, TeamBoardOrder::UNASSIGNED);
    expect(($this->order)())->toBe(['Ana Lima', 'Bia Souza', 'ia', 'sem', 'Caio Reis', 'Davi Rocha']);
});

it('keeps the AI right after the unassigned when only people were ordered before', function () {
    // The state left by the first version: people with a position, the two other columns without.
    foreach ([$this->davi, $this->ana, $this->caio, $this->bia] as $position => $person) {
        User::query()->whereKey($person->id)->update(['board_position' => $position]);
    }

    expect(($this->order)())->toBe(['sem', 'ia', 'Davi Rocha', 'Ana Lima', 'Caio Reis', 'Bia Souza']);
});

it('keeps the order already picked when another column moves', function () {
    ($this->reorder)($this->davi, $this->ana);
    ($this->reorder)($this->caio, $this->davi);

    expect(($this->order)())->toBe(['sem', 'ia', 'Caio Reis', 'Davi Rocha', 'Ana Lima', 'Bia Souza']);
});

it('puts who arrived after the order was picked at the end, by name', function () {
    ($this->reorder)($this->davi, $this->ana);
    User::factory()->create(['name' => 'Zeca Novo']);
    User::factory()->create(['name' => 'Alice Nova']);

    expect(($this->order)())->toBe(['sem', 'ia', 'Davi Rocha', 'Ana Lima', 'Bia Souza', 'Caio Reis', 'Alice Nova', 'Zeca Novo']);
});

it('does nothing for a column placed before itself or that does not exist', function () {
    ($this->reorder)($this->bia, $this->bia);
    ($this->reorder)('bogus', $this->ana);
    ($this->reorder)('999999', $this->ana);

    expect(($this->order)())->toBe(['sem', 'ia', 'Ana Lima', 'Bia Souza', 'Caio Reis', 'Davi Rocha'])
        ->and(User::query()->whereNotNull('board_position')->exists())->toBeFalse();
});

it('goes to the end when the column to stand before does not exist', function () {
    ($this->reorder)($this->ana, 'bogus');

    expect(($this->order)())->toBe(['sem', 'ia', 'Bia Souza', 'Caio Reis', 'Davi Rocha', 'Ana Lima']);
});

it('tells the open boards the order changed', function () {
    Event::fake([StagesChanged::class]);

    ($this->reorder)($this->davi, $this->ana);

    Event::assertDispatched(StagesChanged::class);
});
