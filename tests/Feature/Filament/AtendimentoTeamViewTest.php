<?php

use App\Actions\Atendimento\SetBoardSettings;
use App\Enums\BoardView;
use App\Enums\MessageType;
use App\Enums\StageSort;
use App\Filament\Pages\Atendimento;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-11-16 12:00:00');
    $this->me = loginAsAttendant();
    $this->me->forceFill(['name' => 'Eva Painel'])->save();
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->atendimento = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1, 'color' => '#123456']);
    $this->logistica = Stage::factory()->create(['name' => 'LOGISTICA', 'position' => 2]);
    $this->carlos = User::factory()->create(['name' => 'Carlos Lima']);
    $this->bia = User::factory()->create(['name' => 'Bia Souza']);
    $this->card = fn (Stage $stage, string $name, ?User $assignee = null, array $attributes = []): Conversation => Conversation::factory()
        ->for($stage)
        ->for(Contact::factory()->state(['name' => $name]))
        ->state(['assigned_user_id' => $assignee?->id])
        ->create($attributes);
    $this->team = function (): Testable {
        app(SetBoardSettings::class)->handle($this->me, BoardView::Team);

        return Livewire::test(Atendimento::class);
    };
    $this->events = fn (Conversation $conversation): array => $conversation->messages()->where('type', MessageType::Event)->orderBy('id')->pluck('body')->all();
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('the board opens by stages and remembers the view', function () {
    Livewire::test(Atendimento::class)
        ->assertSeeHtml('data-board-view="stages"')
        ->call('setBoardView', 'team')
        ->assertSeeHtml('data-board-view="team"');

    expect($this->me->fresh()->boardView())->toBe(BoardView::Team);

    Livewire::test(Atendimento::class)->assertSeeHtml('data-board-view="team"');

    Livewire::test(Atendimento::class)->call('setBoardView', 'bogus')->call('setBoardView', 'stages');

    expect($this->me->fresh()->boardView())->toBe(BoardView::Stages);
});

it('the team view has a column for the unassigned, the AI and one per person', function () {
    $davi = User::factory()->create(['name' => 'Davi Rocha']);
    $fabio = User::factory()->create(['name' => 'Fabio Linked']);
    $this->logistica->users()->attach($fabio);
    ($this->card)($this->atendimento, 'Lead Carlos', $this->carlos);
    ($this->card)($this->logistica, 'Lead Bia', $this->bia);
    ($this->card)($this->atendimento, 'Lead Davi Fechado', $davi, ['closed_at' => now()]);
    ($this->card)($this->sdr, 'Lead Bela');

    $columns = ($this->team)()->instance()->teamColumns;

    expect($columns->pluck('key')->all())->toBe(['unassigned', 'ai', (string) $this->bia->id, (string) $this->carlos->id, (string) $fabio->id])
        ->and($columns->pluck('name')->all())->toBe(['Sem responsável', config('services.n8n.ai_name'), 'Bia Souza', 'Carlos Lima', 'Fabio Linked'])
        ->and($columns->pluck('kind')->all())->toBe(['unassigned', 'ai', 'user', 'user', 'user']);

    ($this->team)()
        ->assertSeeHtml('data-team-column="unassigned"')
        ->assertSeeHtml('data-team-column="ai"')
        ->assertDontSeeHtml('data-team-column="'.$davi->id.'"')
        ->assertDontSee('Davi Rocha');
});

it('keeps the unassigned column and drops the AI one when the AI has nothing', function () {
    expect(($this->team)()->instance()->teamColumns->pluck('key')->all())->toBe(['unassigned']);
});

it('puts a conversation of the AI stage in the AI column even with an attendant', function () {
    $withAi = ($this->card)($this->sdr, 'Lead Na Bela', $this->carlos);

    $columns = ($this->team)()->instance()->teamColumns->keyBy('key');

    expect($columns['ai']['conversations']->pluck('id')->all())->toBe([$withAi->id])
        ->and($columns->has((string) $this->carlos->id))->toBeFalse();
});

it('each card shows its stage in the team view', function () {
    ($this->card)($this->atendimento, 'Lead Carlos', $this->carlos);

    ($this->team)()
        ->assertSeeHtml('data-card-stage="ATENDIMENTO"')
        ->assertSeeHtml('#123456')
        ->assertSee('Lead Carlos');
});

it('the team order has no manual option', function () {
    ($this->team)()
        ->assertSeeHtml('data-team-sort')
        ->assertSee('Espera por resposta')
        ->assertSee('Mais recentes')
        ->assertDontSee('Manual')
        ->call('setTeamSort', 'manual')
        ->call('setTeamSort', 'bogus');

    expect($this->me->fresh()->board_settings)->toBe(['view' => 'team']);
});

it('orders the columns with the team order', function () {
    $a = ($this->card)($this->atendimento, 'Ana Exemplo', $this->carlos, ['last_message_at' => now()->subMinutes(5)]);
    $b = ($this->card)($this->atendimento, 'Bruno Exemplo', $this->carlos, ['last_message_at' => now()->subHours(2), 'awaiting_reply_since' => now()->subHours(3)]);
    $c = ($this->card)($this->logistica, 'Carla Exemplo', $this->carlos, ['last_message_at' => now()->subHour(), 'awaiting_reply_since' => now()->subHour()]);

    $component = ($this->team)()->assertSeeInOrder(['Bruno Exemplo', 'Carla Exemplo', 'Ana Exemplo']);
    $ids = fn () => $component->instance()->teamColumns->firstWhere('key', (string) $this->carlos->id)['conversations']->pluck('id')->all();

    expect($ids())->toBe([$b->id, $c->id, $a->id]);

    $component->call('setTeamSort', 'recent')->assertSeeInOrder(['Ana Exemplo', 'Carla Exemplo', 'Bruno Exemplo']);

    expect($this->me->fresh()->teamSort())->toBe(StageSort::Recent)
        ->and($ids())->toBe([$a->id, $c->id, $b->id]);
});

it('keeps the pinned cards on top of each column of the team view', function () {
    ($this->card)($this->atendimento, 'Ana Exemplo', $this->carlos, ['last_message_at' => now()->subMinutes(5)]);
    ($this->card)($this->atendimento, 'Bruno Exemplo', $this->carlos, ['awaiting_reply_since' => now()->subHours(3)]);
    ($this->card)($this->logistica, 'Carla Exemplo', $this->carlos, ['pinned_at' => now(), 'pinned_by_user_id' => $this->bia->id]);
    ($this->card)($this->atendimento, 'Davi Exemplo', null, ['awaiting_reply_since' => now()->subHours(3)]);
    ($this->card)($this->atendimento, 'Elisa Exemplo', null, ['pinned_at' => now(), 'pinned_by_user_id' => $this->bia->id]);

    ($this->team)()
        ->assertSeeInOrder(['Elisa Exemplo', 'Davi Exemplo', 'Carla Exemplo', 'Bruno Exemplo', 'Ana Exemplo'])
        ->call('setTeamSort', 'recent')
        ->assertSeeInOrder(['Elisa Exemplo', 'Davi Exemplo', 'Carla Exemplo']);
});

it('dropping on a person transfers', function () {
    $conversation = ($this->card)($this->atendimento, 'Lead Carlos', $this->carlos);
    $pending = ($this->card)($this->logistica, 'Lead Pendente');

    ($this->team)()
        ->call('transferByDrag', $conversation->id, 0, (string) $this->bia->id)
        ->assertNotified('Conversa transferida')
        ->call('transferByDrag', $pending->id, 3, $this->bia->id);

    expect($conversation->fresh()->assigned_user_id)->toBe($this->bia->id)
        ->and($conversation->fresh()->stage_id)->toBe($this->atendimento->id)
        ->and(($this->events)($conversation))->toBe(['Atendimento transferido de Carlos Lima para Bia Souza'])
        ->and($pending->fresh()->assigned_user_id)->toBe($this->bia->id)
        ->and($pending->fresh()->stage_id)->toBe($this->logistica->id)
        ->and(($this->events)($pending))->toBe(['Atendimento atribuído a Bia Souza'])
        ->and(Message::query()->where('type', MessageType::Note)->count())->toBe(0);
});

it('dropping on the unassigned column returns the conversation', function () {
    $conversation = ($this->card)($this->atendimento, 'Lead Carlos', $this->carlos, ['awaiting_reply_since' => now()->subHour()]);

    ($this->team)()->call('transferByDrag', $conversation->id, 0, 'unassigned');

    expect($conversation->fresh()->assigned_user_id)->toBeNull()
        ->and($conversation->fresh()->awaiting_reply_since?->toDateTimeString())->toBe('2026-11-16 11:00:00')
        ->and(($this->events)($conversation))->toBe(['Eva Painel devolveu a conversa para Pendentes']);
});

it('dropping on the same column does nothing', function () {
    $conversation = ($this->card)($this->atendimento, 'Lead Carlos', $this->carlos);
    $pending = ($this->card)($this->atendimento, 'Lead Pendente');

    ($this->team)()
        ->call('transferByDrag', $conversation->id, 2, (string) $this->carlos->id)
        ->call('transferByDrag', $pending->id, 0, 'unassigned')
        ->assertNotNotified();

    expect(($this->events)($conversation))->toBe([])
        ->and(($this->events)($pending))->toBe([])
        ->and($conversation->fresh()->assigned_user_id)->toBe($this->carlos->id);
});

it('the AI column neither gives nor takes', function () {
    $withAi = ($this->card)($this->sdr, 'Lead Bela');
    $human = ($this->card)($this->atendimento, 'Lead Carlos', $this->carlos);

    ($this->team)()
        ->call('transferByDrag', $withAi->id, 0, (string) $this->bia->id)
        ->assertNotified('Conversas com a IA não são transferidas por aqui');

    ($this->team)()
        ->call('transferByDrag', $human->id, 0, 'ai')
        ->assertNotified('Conversas com a IA não são transferidas por aqui');

    ($this->team)()->assertDontSeeHtml('data-transfer-target="ai"');

    expect($withAi->fresh()->assigned_user_id)->toBeNull()
        ->and($human->fresh()->assigned_user_id)->toBe($this->carlos->id)
        ->and($human->fresh()->stage_id)->toBe($this->atendimento->id)
        ->and(($this->events)($withAi))->toBe([])
        ->and(($this->events)($human))->toBe([]);
});

it('ignores an unknown column', function () {
    $conversation = ($this->card)($this->atendimento, 'Lead Carlos', $this->carlos);

    ($this->team)()->call('transferByDrag', $conversation->id, 0, 'bogus')->assertNotNotified();

    expect(($this->events)($conversation))->toBe([]);
});

it('a stale board becomes a notification', function () {
    $closed = ($this->card)($this->atendimento, 'Lead Fechado', $this->carlos);
    $board = ($this->team)();
    $closed->forceFill(['closed_at' => now()])->save();

    $board->call('transferByDrag', $closed->id, 0, (string) $this->bia->id)
        ->assertNotified('Esta conversa não pode ser transferida');

    $conversation = ($this->card)($this->atendimento, 'Lead Carlos', $this->carlos);

    ($this->team)()->call('transferByDrag', $conversation->id, 0, '999999')
        ->assertNotified('Atendente não encontrado');

    // The card was still under Carlos on screen, someone already gave it to Bia.
    $conversation->forceFill(['assigned_user_id' => $this->bia->id])->save();
    $board = ($this->team)();
    $conversation->forceFill(['assigned_user_id' => $this->carlos->id])->save();
    $board->call('transferByDrag', $conversation->id, 0, (string) $this->carlos->id)->assertNotNotified();

    expect(($this->events)($closed))->toBe([])
        ->and(($this->events)($conversation))->toBe([])
        ->and($closed->fresh()->assigned_user_id)->toBe($this->carlos->id);
});

it('the phone menu transfers the same way', function () {
    $conversation = ($this->card)($this->atendimento, 'Lead Carlos', $this->carlos);
    $this->atendimento->users()->attach($this->bia);

    ($this->team)()
        ->assertSeeHtml('data-transfer-menu="'.$conversation->id.'"')
        ->assertSeeHtml('data-transfer-target="unassigned"')
        ->assertSeeHtml('data-transfer-target="'.$this->bia->id.'"')
        ->assertSee('Transferir para')
        ->call('transferToColumn', $conversation->id, (string) $this->bia->id);

    expect($conversation->fresh()->assigned_user_id)->toBe($this->bia->id);

    ($this->team)()->call('transferToColumn', $conversation->id, 'unassigned');

    expect($conversation->fresh()->assigned_user_id)->toBeNull();
});

it('leaves simulations and legacy out of every column', function () {
    Conversation::factory()->simulation()->for($this->atendimento)->for(Contact::factory()->state(['name' => 'Lead Simulado']))->assignedTo($this->carlos)->create();
    Conversation::factory()->legacy()->for($this->atendimento)->for(Contact::factory()->state(['name' => 'Lead Legado']))->assignedTo($this->bia)->create();

    $component = ($this->team)()->assertDontSee('Lead Simulado')->assertDontSee('Lead Legado');

    expect($component->instance()->teamColumns->pluck('key')->all())->toBe(['unassigned']);
});
