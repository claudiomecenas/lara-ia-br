<?php

use App\Actions\Atendimento\ReorderStages;
use App\Actions\Atendimento\ReorderTeamColumns;
use App\Actions\Atendimento\SetBoardSettings;
use App\Enums\BoardView;
use App\Filament\Pages\Atendimento;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsAttendant();
    $this->me->forceFill(['name' => 'Eva Painel'])->save();
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->atendimento = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    $this->logistica = Stage::factory()->create(['name' => 'LOGISTICA', 'position' => 2]);
    $this->ana = User::factory()->create(['name' => 'Ana Lima']);
    $this->bia = User::factory()->create(['name' => 'Bia Souza']);
    $this->caio = User::factory()->create(['name' => 'Caio Reis']);

    foreach ([$this->ana, $this->bia, $this->caio] as $person) {
        Conversation::factory()->for($this->atendimento)->for(Contact::factory())->state(['assigned_user_id' => $person->id])->create();
    }

    Conversation::factory()->for($this->sdr)->for(Contact::factory())->create();

    $this->team = function (?User $user = null): Testable {
        app(SetBoardSettings::class)->handle($user ?? $this->me, BoardView::Team);

        return Livewire::actingAs($user ?? $this->me)->test(Atendimento::class);
    };
    /** The keys of the columns as drawn, and of the chips of the phone strip. */
    $this->drawn = function (Testable $component, string $attribute = 'data-team-column'): array {
        preg_match_all('/'.$attribute.'="([^"]+)"/', $component->html(), $matches);

        return $matches[1];
    };
    $this->keys = fn (User|string ...$columns): array => array_map(fn (User|string $column): string => $column instanceof User ? (string) $column->id : $column, $columns);
});

it('shows the unassigned, the AI and the people by name while nobody ordered the columns', function () {
    expect(($this->drawn)(($this->team)()))->toBe(($this->keys)('unassigned', 'ai', $this->ana, $this->bia, $this->caio));
});

it('moves the column of a person to the index where it was dropped', function () {
    $component = ($this->team)()->call('reorderTeamColumns', (string) $this->caio->id, 0);

    expect(($this->drawn)($component))->toBe(($this->keys)($this->caio, 'unassigned', 'ai', $this->ana, $this->bia));

    $component->call('reorderTeamColumns', (string) $this->bia->id, 3);

    expect(($this->drawn)($component))->toBe(($this->keys)($this->caio, 'unassigned', 'ai', $this->bia, $this->ana));
});

it('moves the column of the AI and the unassigned one too', function () {
    $component = ($this->team)()
        ->call('reorderTeamColumns', 'ai', 4)
        ->call('reorderTeamColumns', 'unassigned', 2);

    expect(($this->drawn)($component))->toBe(($this->keys)($this->ana, $this->bia, 'unassigned', $this->caio, 'ai'));
});

it('ignores a column that is not on the board', function () {
    $outsider = User::factory()->create(['name' => 'Zeca Fora']);

    $component = ($this->team)()
        ->call('reorderTeamColumns', (string) $outsider->id, 1)
        ->call('reorderTeamColumns', 'bogus', 1);

    expect(($this->drawn)($component))->toBe(($this->keys)('unassigned', 'ai', $this->ana, $this->bia, $this->caio))
        ->and(User::query()->whereNotNull('board_position')->exists())->toBeFalse();
});

it('shows to everyone the order one person picked', function () {
    ($this->team)()->call('reorderTeamColumns', 'ai', 4);

    expect(($this->drawn)(($this->team)($this->bia)))->toBe(($this->keys)('unassigned', $this->ana, $this->bia, $this->caio, 'ai'));
});

it('keeps the place of the AI column while it has nothing to show', function () {
    ($this->team)()->call('reorderTeamColumns', 'ai', 2);
    Conversation::query()->where('stage_id', $this->sdr->id)->get()->each->forceFill(['stage_id' => $this->atendimento->id])->each->save();

    expect(($this->drawn)(($this->team)()))->toBe(($this->keys)('unassigned', $this->ana, $this->bia, $this->caio));

    Conversation::factory()->for($this->sdr)->for(Contact::factory())->create();

    expect(($this->drawn)(($this->team)()))->toBe(($this->keys)('unassigned', $this->ana, 'ai', $this->bia, $this->caio));
});

it('keeps on the phone strip the order picked on the computer', function () {
    app(ReorderTeamColumns::class)->handle((string) $this->caio->id, 'unassigned');

    $component = ($this->team)();

    expect(($this->drawn)($component, 'data-team-chip'))->toBe(($this->keys)($this->caio, 'unassigned', 'ai', $this->ana, $this->bia))
        ->and(($this->drawn)($component, 'data-team-chip'))->toBe(($this->drawn)($component));
});

it('keeps on the phone strip the order of the stages picked on the computer', function () {
    app(ReorderStages::class)->handle($this->logistica, 0);

    $component = Livewire::test(Atendimento::class);
    $expected = array_map(strval(...), [$this->logistica->id, $this->sdr->id, $this->atendimento->id]);

    expect(($this->drawn)($component, 'data-stage-chip'))->toBe($expected)
        ->and(($this->drawn)($component, 'data-stage-column'))->toBe($expected);
});

it('puts who has no place yet after the ordered people, by name', function () {
    app(ReorderTeamColumns::class)->handle((string) $this->caio->id, (string) $this->ana->id);
    $alice = User::factory()->create(['name' => 'Alice Nova']);
    Conversation::factory()->for($this->atendimento)->for(Contact::factory())->state(['assigned_user_id' => $alice->id])->create();

    expect(($this->drawn)(($this->team)()))->toBe(($this->keys)('unassigned', 'ai', $this->caio, $this->ana, $this->bia, $alice));
});

it('drags every column by its name, the fixed ones included', function () {
    $html = ($this->team)()->html();

    expect($html)->toContain('wire:sort="reorderTeamColumns"')
        ->and(substr_count($html, 'data-team-column-handle'))->toBe(5)
        ->and($html)->toContain('wire:sort:item="'.$this->ana->id.'"')
        ->and($html)->toContain('wire:sort:item="unassigned"')
        ->and($html)->toContain('wire:sort:item="ai"');
});
