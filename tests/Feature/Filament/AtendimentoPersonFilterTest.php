<?php

use App\Actions\Atendimento\SetBoardSettings;
use App\Actions\Atendimento\SetStageSort;
use App\Enums\BoardView;
use App\Enums\StageSort;
use App\Filament\Pages\Atendimento;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-11-16 12:00:00');
    $this->me = loginAsAttendant();
    $this->me->forceFill(['name' => 'Eva Painel'])->save();
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->stage = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    $this->carlos = User::factory()->create(['name' => 'Carlos Lima']);
    $this->bia = User::factory()->create(['name' => 'Bia Souza']);
    $this->card = fn (Stage $stage, string $name, ?User $assignee = null, array $attributes = []): Conversation => Conversation::factory()
        ->for($stage)
        ->for(Contact::factory()->state(['name' => $name]))
        ->state(['assigned_user_id' => $assignee?->id])
        ->create($attributes);
    $this->ids = fn (Stage $stage): array => Conversation::query()->where('stage_id', $stage->id)->open()->ordered()->pluck('id')->all();
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('offers everyone, mine, unassigned and each person with an open conversation', function () {
    ($this->card)($this->stage, 'Ana Exemplo', $this->carlos);
    ($this->card)($this->stage, 'Bruno Exemplo', $this->bia);
    ($this->card)($this->stage, 'Carla Exemplo', $this->me);
    ($this->card)($this->stage, 'Davi Exemplo', User::factory()->create(['name' => 'Zeca Fechado']), ['closed_at' => now()]);
    User::factory()->create(['name' => 'Sem Conversa']);

    $options = Livewire::test(Atendimento::class)
        ->assertSeeHtml('data-person-filter')
        ->instance()
        ->personOptions();

    expect($options)->toBe([
        'all' => 'Todos',
        'mine' => 'Meus',
        'unassigned' => 'Sem responsável',
        $this->bia->id => 'Bia Souza',
        $this->carlos->id => 'Carlos Lima',
        $this->me->id => 'Eva Painel',
    ]);
});

it('leaves in each column only the cards of the filter, counting what is on screen', function (string $person, array $visible, array $hidden) {
    ($this->card)($this->sdr, 'Lead Na Bela');
    ($this->card)($this->stage, 'Ana Exemplo', $this->carlos);
    ($this->card)($this->stage, 'Carla Exemplo', $this->me);
    ($this->card)($this->stage, 'Pedro Pendente');

    $value = match ($person) {
        'carlos' => (string) $this->carlos->id,
        default => $person,
    };

    $page = Livewire::test(Atendimento::class)->set('person', $value);

    foreach ($visible as $name) {
        $page->assertSee($name);
    }

    foreach ($hidden as $name) {
        $page->assertDontSee($name);
    }

    $stageCount = count(array_diff($visible, ['Lead Na Bela']));
    $sdrCount = in_array('Lead Na Bela', $visible, true) ? 1 : 0;

    $page->assertSeeHtml('data-stage-chip="'.$this->stage->id.'" data-stage-chip-count="'.$stageCount.'"')
        ->assertSeeHtml('data-stage-chip="'.$this->sdr->id.'" data-stage-chip-count="'.$sdrCount.'"');
})->with([
    'todos' => ['all', ['Lead Na Bela', 'Ana Exemplo', 'Carla Exemplo', 'Pedro Pendente'], []],
    'meus' => ['mine', ['Carla Exemplo'], ['Lead Na Bela', 'Ana Exemplo', 'Pedro Pendente']],
    'sem responsável' => ['unassigned', ['Lead Na Bela', 'Pedro Pendente'], ['Ana Exemplo', 'Carla Exemplo']],
    'uma pessoa' => ['carlos', ['Ana Exemplo'], ['Lead Na Bela', 'Carla Exemplo', 'Pedro Pendente']],
]);

it('treats an unknown value as everyone', function (string $value) {
    ($this->card)($this->stage, 'Ana Exemplo', $this->carlos);
    ($this->card)($this->stage, 'Pedro Pendente');

    Livewire::test(Atendimento::class)
        ->set('person', $value)
        ->assertSee('Ana Exemplo')
        ->assertSee('Pedro Pendente')
        ->assertSeeHtml('data-stage-chip="'.$this->stage->id.'" data-stage-chip-count="2"');
})->with(['bogus', '999999', '']);

it('has no person filter in the team view', function () {
    app(SetBoardSettings::class)->handle($this->me, BoardView::Team);

    Livewire::test(Atendimento::class)->assertDontSeeHtml('data-person-filter');
});

it('opens again on everyone', function () {
    ($this->card)($this->stage, 'Ana Exemplo', $this->carlos);
    ($this->card)($this->stage, 'Pedro Pendente');

    Livewire::test(Atendimento::class)->set('person', 'unassigned')->assertDontSee('Ana Exemplo');

    Livewire::test(Atendimento::class)
        ->assertSet('person', 'all')
        ->assertSee('Ana Exemplo')
        ->assertSee('Pedro Pendente');
});

it('dragging with the filter on keeps the hidden cards in their relative place', function () {
    app(SetStageSort::class)->handle($this->me, $this->stage, StageSort::Manual);
    $a = ($this->card)($this->stage, 'Ana Exemplo', $this->me, ['position' => 0]);
    $b = ($this->card)($this->stage, 'Bruno Exemplo', $this->carlos, ['position' => 1]);
    $c = ($this->card)($this->stage, 'Carla Exemplo', $this->me, ['position' => 2]);
    $d = ($this->card)($this->stage, 'Davi Exemplo', $this->carlos, ['position' => 3]);

    Livewire::test(Atendimento::class)
        ->set('person', 'mine')
        ->call('moveConversation', $c->id, 0, $this->stage->id);

    expect(($this->ids)($this->stage))->toBe([$c->id, $a->id, $b->id, $d->id]);
});

it('dragging with the filter on and a pinned card keeps the hidden cards in their relative place', function () {
    app(SetStageSort::class)->handle($this->me, $this->stage, StageSort::Manual);
    $a = ($this->card)($this->stage, 'Ana Exemplo', $this->me, ['position' => 0]);
    $b = ($this->card)($this->stage, 'Bruno Exemplo', $this->carlos, ['position' => 1]);
    $c = ($this->card)($this->stage, 'Carla Exemplo', $this->me, ['position' => 2, 'pinned_at' => now(), 'pinned_by_user_id' => $this->carlos->id]);
    $d = ($this->card)($this->stage, 'Davi Exemplo', $this->carlos, ['position' => 3]);

    // Mine, as seen: C (pinned), A. Dropping A above C: the pinned one stays on top.
    Livewire::test(Atendimento::class)
        ->set('person', 'mine')
        ->call('moveConversation', $a->id, 0, $this->stage->id)
        ->assertSeeInOrder(['Carla Exemplo', 'Ana Exemplo']);

    $order = ($this->ids)($this->stage);

    expect(array_search($b->id, $order, true))->toBeLessThan(array_search($d->id, $order, true))
        ->and($this->me->fresh()->stageSort($this->stage))->toBe(StageSort::Manual);
});

it('dragging inside a sorted column with the filter on keeps the hidden cards and turns it manual', function () {
    // Seen by "Espera por resposta": B (3h), D (2h), A (1h), C (answered). Mine: A, C. Dropping C on top.
    $a = ($this->card)($this->stage, 'Ana Exemplo', $this->me, ['position' => 0, 'awaiting_reply_since' => now()->subHour()]);
    $b = ($this->card)($this->stage, 'Bruno Exemplo', $this->carlos, ['position' => 1, 'awaiting_reply_since' => now()->subHours(3)]);
    $c = ($this->card)($this->stage, 'Carla Exemplo', $this->me, ['position' => 2, 'last_message_at' => now()->subMinutes(5)]);
    $d = ($this->card)($this->stage, 'Davi Exemplo', $this->carlos, ['position' => 3, 'awaiting_reply_since' => now()->subHours(2)]);

    Livewire::test(Atendimento::class)
        ->set('person', 'mine')
        ->call('moveConversation', $c->id, 0, $this->stage->id);

    expect(($this->ids)($this->stage))->toBe([$b->id, $d->id, $c->id, $a->id])
        ->and($this->me->fresh()->stageSort($this->stage))->toBe(StageSort::Manual);
});

it('drops a card from another stage before the visible card at the drop index when the target is manual', function () {
    app(SetStageSort::class)->handle($this->me, $this->stage, StageSort::Manual);
    $a = ($this->card)($this->stage, 'Ana Exemplo', $this->me, ['position' => 0]);
    $b = ($this->card)($this->stage, 'Bruno Exemplo', $this->carlos, ['position' => 1]);
    $c = ($this->card)($this->stage, 'Carla Exemplo', $this->me, ['position' => 2]);
    $source = Stage::factory()->create(['name' => 'LOGISTICA', 'position' => 2]);
    $moved = ($this->card)($source, 'Mara Exemplo', $this->me);

    Livewire::test(Atendimento::class)
        ->set('person', 'mine')
        ->call('moveConversation', $moved->id, 1, $this->stage->id);

    expect(($this->ids)($this->stage))->toBe([$a->id, $b->id, $moved->id, $c->id]);
});

it('drops a card from another stage at the end when the drop index is past the visible cards', function () {
    app(SetStageSort::class)->handle($this->me, $this->stage, StageSort::Manual);
    $a = ($this->card)($this->stage, 'Ana Exemplo', $this->me, ['position' => 0]);
    $b = ($this->card)($this->stage, 'Bruno Exemplo', $this->carlos, ['position' => 1]);
    $source = Stage::factory()->create(['name' => 'LOGISTICA', 'position' => 2]);
    $moved = ($this->card)($source, 'Mara Exemplo', $this->me);

    Livewire::test(Atendimento::class)
        ->set('person', 'mine')
        ->call('moveConversation', $moved->id, 1, $this->stage->id);

    expect(($this->ids)($this->stage))->toBe([$a->id, $b->id, $moved->id]);
});

it('merges the visible new order with the hidden cards', function (array $full, array $visibleNew, array $expected) {
    expect(Atendimento::mergeHidden($full, $visibleNew))->toBe($expected);
})->with([
    'the brief: C before A, B and D hidden' => [[1, 2, 3, 4], [3, 1], [3, 1, 2, 4]],
    'a hidden card first stays first' => [[9, 1, 2, 3], [3, 1, 2], [9, 3, 1, 2]],
    'a hidden card follows the card before it' => [[1, 2, 3, 4, 5], [1, 5, 3], [1, 2, 5, 3, 4]],
    'a hidden card after the dragged one keeps its place among the others' => [[1, 2, 3, 4], [3, 4, 1], [2, 3, 4, 1]],
    'a card dragged to the end goes after the hidden ones' => [[1, 2, 3, 4], [2, 3, 1], [2, 3, 4, 1]],
    'a card dragged down past hidden ones' => [[1, 2, 3, 4, 5], [3, 5, 1], [2, 3, 4, 5, 1]],
    'a swap of two moves the lower card up' => [[1, 2, 3, 4, 5], [3, 1, 5], [3, 1, 2, 4, 5]],
    'all visible' => [[1, 2, 3], [2, 3, 1], [2, 3, 1]],
    'none visible' => [[1, 2, 3], [], [1, 2, 3]],
    'nothing moved' => [[1, 2, 3, 4], [1, 3], [1, 2, 3, 4]],
    'a new card is placed where it was dropped' => [[1, 2, 3], [1, 7, 3], [1, 2, 7, 3]],
    'a new card at the end' => [[1, 2, 3], [1, 3, 7], [1, 2, 3, 7]],
]);

it('takes the dragged card as the one that moved, whatever the order', function (array $full, array $visibleNew, int $dragged, array $expected) {
    expect(Atendimento::mergeHidden($full, $visibleNew, $dragged))->toBe($expected);
})->with([
    'A dragged below B, H hidden after A' => [[1, 2, 3], [3, 1], 1, [2, 3, 1]],
    'B dragged above A, H hidden after A' => [[1, 2, 3], [3, 1], 3, [3, 1, 2]],
    'C dragged to the top, B and D hidden' => [[1, 2, 3, 4], [3, 1], 3, [3, 1, 2, 4]],
    'a card dragged to the end goes after the hidden ones' => [[1, 2, 3, 4], [2, 3, 1], 1, [2, 3, 4, 1]],
    'nothing moved' => [[1, 2, 3, 4], [1, 3], 3, [1, 2, 3, 4]],
]);

it('dragging a card below its visible neighbour moves that card, not the neighbour', function () {
    app(SetStageSort::class)->handle($this->me, $this->stage, StageSort::Manual);
    $a = ($this->card)($this->stage, 'Ana Exemplo', $this->me, ['position' => 0]);
    $h = ($this->card)($this->stage, 'Hugo Escondido', $this->carlos, ['position' => 1]);
    $b = ($this->card)($this->stage, 'Bruno Exemplo', $this->me, ['position' => 2]);

    Livewire::test(Atendimento::class)
        ->set('person', 'mine')
        ->call('moveConversation', $a->id, 1, $this->stage->id);

    expect(($this->ids)($this->stage))->toBe([$h->id, $b->id, $a->id]);
});

it('goes back to everyone when the chosen person leaves the options', function () {
    $ana = ($this->card)($this->stage, 'Ana Exemplo', $this->carlos);
    ($this->card)($this->stage, 'Pedro Pendente');

    $page = Livewire::test(Atendimento::class)
        ->set('person', (string) $this->carlos->id)
        ->assertSet('person', (string) $this->carlos->id);

    $ana->forceFill(['closed_at' => now()])->save();

    $page->call('refreshBoard')
        ->assertSet('person', 'all')
        ->assertSee('Pedro Pendente');
});
