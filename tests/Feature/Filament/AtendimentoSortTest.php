<?php

use App\Actions\Atendimento\SetStageSort;
use App\Actions\Atendimento\TransferConversation;
use App\Enums\StageSort;
use App\Filament\Pages\Atendimento;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Livewire;

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-11-13 12:00:00');
    $this->me = loginAsAttendant();
    $this->stage = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 0]);
    $this->card = fn (string $name, array $attributes): Conversation => Conversation::factory()->for($this->stage)
        ->for(Contact::factory()->state(['name' => $name]))->create($attributes);
    // A: answered, latest activity. B: waits for 3 hours. C: waits for 1 hour. Manual order: C, A, B.
    $this->a = ($this->card)('Ana Exemplo', ['position' => 1, 'last_message_at' => now()->subMinutes(5)]);
    $this->b = ($this->card)('Bruno Exemplo', ['position' => 2, 'last_message_at' => now()->subHours(2), 'awaiting_reply_since' => now()->subHours(3)]);
    $this->c = ($this->card)('Carla Exemplo', ['position' => 0, 'last_message_at' => now()->subHour(), 'awaiting_reply_since' => now()->subHour()]);
    $this->sort = fn (StageSort $sort, ?User $user = null) => app(SetStageSort::class)->handle($user ?? $this->me, $this->stage, $sort);
    $this->ids = fn (): array => Conversation::query()->where('stage_id', $this->stage->id)->open()->ordered()->pluck('id')->all();
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('shows a stage waiting for a reply by default, the longest wait first', function () {
    Livewire::test(Atendimento::class)->assertSeeInOrder(['Bruno Exemplo', 'Carla Exemplo', 'Ana Exemplo']);
});

it('orders by the latest message when picked', function () {
    ($this->sort)(StageSort::Recent);

    Livewire::test(Atendimento::class)->assertSeeInOrder(['Ana Exemplo', 'Carla Exemplo', 'Bruno Exemplo']);
});

it('follows the dragged order when manual', function () {
    ($this->sort)(StageSort::Manual);

    Livewire::test(Atendimento::class)->assertSeeInOrder(['Carla Exemplo', 'Ana Exemplo', 'Bruno Exemplo']);
});

it('keeps the order of each user', function () {
    ($this->sort)(StageSort::Recent);
    $colleague = loginAsAttendant();

    Livewire::actingAs($colleague)->test(Atendimento::class)->assertSeeInOrder(['Bruno Exemplo', 'Carla Exemplo', 'Ana Exemplo']);
});

it('lets the user pick the order and shows the current one', function () {
    Livewire::test(Atendimento::class)
        ->assertSeeHtml('data-stage-sort="'.$this->stage->id.'"')
        ->assertSeeHtml('aria-label="Ordem de ATENDIMENTO"')
        ->call('setStageSort', $this->stage->id, 'recent')
        ->assertSeeInOrder(['Ana Exemplo', 'Carla Exemplo', 'Bruno Exemplo']);

    expect($this->me->fresh()->stageSort($this->stage))->toBe(StageSort::Recent)
        ->and(Atendimento::sortConversations(new Collection, StageSort::Recent))->toBeEmpty();
});

it('ignores an unknown order', function () {
    Livewire::test(Atendimento::class)->call('setStageSort', $this->stage->id, 'bogus')->assertOk();

    expect($this->me->fresh()->stage_sorts)->toBeNull();
});

it('turns the stage manual for who drags inside it, keeping the order he saw', function () {
    $colleague = User::factory()->create();

    // Seen: B, C, A. Dropping A on top gives A, B, C.
    Livewire::test(Atendimento::class)->call('moveConversation', $this->a->id, 0, $this->stage->id);

    expect(($this->ids)())->toBe([$this->a->id, $this->b->id, $this->c->id])
        ->and($this->me->fresh()->stageSort($this->stage))->toBe(StageSort::Manual)
        ->and($colleague->fresh()->stageSort($this->stage))->toBe(StageSort::Awaiting);
});

it('keeps the shared order when dragging inside a manual stage, as before', function () {
    ($this->sort)(StageSort::Manual);

    Livewire::test(Atendimento::class)->call('moveConversation', $this->b->id, 0, $this->stage->id);

    expect(($this->ids)())->toBe([$this->b->id, $this->c->id, $this->a->id]);
});

it('drops a card dragged from another stage at the top of the manual order when the target is sorted', function () {
    $source = Stage::factory()->create(['name' => 'LOGISTICA', 'position' => 1]);
    $moved = Conversation::factory()->for($source)->create();

    Livewire::test(Atendimento::class)->call('moveConversation', $moved->id, 2, $this->stage->id);

    expect(($this->ids)()[0])->toBe($moved->id)
        ->and($this->me->fresh()->stageSort($this->stage))->toBe(StageSort::Awaiting);
});

it('drops it where it was let go when the target is manual', function () {
    ($this->sort)(StageSort::Manual);
    $source = Stage::factory()->create(['name' => 'LOGISTICA', 'position' => 1]);
    $moved = Conversation::factory()->for($source)->create();

    Livewire::test(Atendimento::class)->call('moveConversation', $moved->id, 2, $this->stage->id);

    expect(($this->ids)()[2])->toBe($moved->id);
});

it('puts a card handed off by the ai on top with its yellow mark', function () {
    ($this->card)('Daniel Exemplo', ['position' => 3, 'handed_off_at' => now()->subHours(5), 'awaiting_reply_since' => now()->subHours(5)]);

    Livewire::test(Atendimento::class)
        ->assertSeeInOrder(['Daniel Exemplo', 'Bruno Exemplo', 'Carla Exemplo', 'Ana Exemplo'])
        ->assertSeeHtml('data-attention="handoff"');
});

describe('pinned cards', function () {
    beforeEach(function () {
        $this->pin = fn (Conversation ...$cards) => collect($cards)->each(fn (Conversation $card) => $card->forceFill(['pinned_at' => now(), 'pinned_by_user_id' => $this->me->id])->save());
    });

    it('stay on top in every order', function (StageSort $sort, array $expected) {
        ($this->pin)($this->a);
        ($this->sort)($sort);

        Livewire::test(Atendimento::class)->assertSeeInOrder($expected);
    })->with([
        'waiting for a reply' => [StageSort::Awaiting, ['Ana Exemplo', 'Bruno Exemplo', 'Carla Exemplo']],
        'latest' => [StageSort::Recent, ['Ana Exemplo', 'Carla Exemplo', 'Bruno Exemplo']],
        'manual' => [StageSort::Manual, ['Ana Exemplo', 'Carla Exemplo', 'Bruno Exemplo']],
    ]);

    it('follow the order of the column among themselves', function () {
        ($this->pin)($this->a, $this->b);

        Livewire::test(Atendimento::class)->assertSeeInOrder(['Bruno Exemplo', 'Ana Exemplo', 'Carla Exemplo']);
    });

    it('are on top for everyone, whatever order each one picked', function () {
        ($this->pin)($this->b);
        $colleague = loginAsAttendant();
        ($this->sort)(StageSort::Recent, $colleague);

        Livewire::actingAs($colleague)->test(Atendimento::class)->assertSeeInOrder(['Bruno Exemplo', 'Ana Exemplo', 'Carla Exemplo']);
        Livewire::actingAs($this->me)->test(Atendimento::class)->assertSeeInOrder(['Bruno Exemplo', 'Carla Exemplo', 'Ana Exemplo']);
    });

    it('keep the top when a common card is dropped above them in a manual stage', function () {
        ($this->pin)($this->a);
        ($this->sort)(StageSort::Manual);

        // Seen: A (pinned), C, B. Dropping B on top.
        Livewire::test(Atendimento::class)
            ->call('moveConversation', $this->b->id, 0, $this->stage->id)
            ->assertSeeInOrder(['Ana Exemplo', 'Bruno Exemplo', 'Carla Exemplo']);

        expect($this->me->fresh()->stageSort($this->stage))->toBe(StageSort::Manual);
    });

    it('go back to the top when dropped among the common cards of a manual stage', function () {
        ($this->pin)($this->a);
        ($this->sort)(StageSort::Manual);

        Livewire::test(Atendimento::class)
            ->call('moveConversation', $this->a->id, 2, $this->stage->id)
            ->assertSeeInOrder(['Ana Exemplo', 'Carla Exemplo', 'Bruno Exemplo']);
    });

    it('let a card from another stage land where it was dropped in a manual stage', function () {
        ($this->pin)($this->a);
        ($this->sort)(StageSort::Manual);
        $source = Stage::factory()->create(['name' => 'LOGISTICA', 'position' => 1]);
        $moved = Conversation::factory()->for($source)->for(Contact::factory()->state(['name' => 'Davi Exemplo']))->create();

        // Seen: A (pinned), C, B. Dropped at index 1: before C.
        Livewire::test(Atendimento::class)
            ->call('moveConversation', $moved->id, 1, $this->stage->id)
            ->assertSeeInOrder(['Ana Exemplo', 'Davi Exemplo', 'Carla Exemplo', 'Bruno Exemplo']);
    });

    it('let a card from another stage dropped on the pinned ones land right below them', function (int $pinnedPosition, int $index) {
        ($this->pin)($this->a);
        $this->a->forceFill(['position' => $pinnedPosition])->save();
        ($this->sort)(StageSort::Manual);
        $source = Stage::factory()->create(['name' => 'LOGISTICA', 'position' => 1]);
        $moved = Conversation::factory()->for($source)->for(Contact::factory()->state(['name' => 'Davi Exemplo']))->create();

        // Seen: A (pinned), C, B, wherever A sits in the manual order.
        Livewire::test(Atendimento::class)
            ->call('moveConversation', $moved->id, $index, $this->stage->id)
            ->assertSeeInOrder(['Ana Exemplo', 'Davi Exemplo', 'Carla Exemplo', 'Bruno Exemplo']);
    })->with([
        'pinned in the middle of the manual order, dropped on top' => [1, 0],
        'pinned last in the manual order, dropped on top' => [9, 0],
    ]);

    it('stay on top when someone drags inside a sorted stage, which turns manual for him', function () {
        ($this->pin)($this->a);

        // Seen: A (pinned), B, C. Dropping C at index 1.
        Livewire::test(Atendimento::class)
            ->call('moveConversation', $this->c->id, 1, $this->stage->id)
            ->assertSeeInOrder(['Ana Exemplo', 'Carla Exemplo', 'Bruno Exemplo']);

        expect($this->me->fresh()->stageSort($this->stage))->toBe(StageSort::Manual);
    });

    it('follow the card to another stage and to another attendant', function () {
        ($this->pin)($this->a);
        $target = Stage::factory()->create(['name' => 'LOGISTICA', 'position' => 1]);
        Conversation::factory()->for($target)->for(Contact::factory()->state(['name' => 'Davi Exemplo']))->create(['awaiting_reply_since' => now()->subDay()]);

        Livewire::test(Atendimento::class)
            ->call('moveConversationToStage', $this->a->id, $target->id)
            ->assertSeeInOrder(['LOGISTICA', 'Ana Exemplo', 'Davi Exemplo']);

        app(TransferConversation::class)->handle($this->a->fresh(), $this->me, User::factory()->create(), null, null);

        expect($this->a->fresh()->isPinned())->toBeTrue()
            ->and($this->a->fresh()->pinned_by_user_id)->toBe($this->me->id);
    });
});
