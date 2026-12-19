<?php

use App\Actions\Atendimento\SetBoardSettings;
use App\Enums\BoardView;
use App\Filament\Pages\Atendimento;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Filament\Notifications\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsAttendant();
    $this->other = User::factory()->create(['name' => 'Bia Souza']);
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->stage = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    $this->card = fn (string $name, array $attributes = [], ?Stage $stage = null): Conversation => Conversation::factory()
        ->for($stage ?? $this->stage)
        ->for(Contact::factory()->state(['name' => $name]))
        ->create($attributes);
    $this->pinnedBy = fn (User $user): array => ['pinned_at' => now(), 'pinned_by_user_id' => $user->id];
});

it('pins and unpins with the icon of the card', function () {
    $conversation = ($this->card)('Ana Exemplo');

    $component = Livewire::test(Atendimento::class)->call('togglePin', $conversation->id, true);

    expect($conversation->fresh()->isPinned())->toBeTrue()
        ->and($conversation->fresh()->pinned_by_user_id)->toBe($this->me->id);

    $component->call('togglePin', $conversation->id, false);

    expect($conversation->fresh()->isPinned())->toBeFalse();
});

it('does what the icon said, even when the board was stale', function () {
    $mine = ($this->card)('Ana Exemplo', ($this->pinnedBy)($this->me));
    $loose = ($this->card)('Bruno Exemplo');

    // The icon still said "Fixar" on a card I had already pinned in another tab: it stays pinned.
    Livewire::test(Atendimento::class)
        ->call('togglePin', $mine->id, true)
        ->assertNotified(Notification::make()->danger()->title('A conversa já está fixada'))
        ->call('togglePin', $loose->id, false)
        ->assertNotified(Notification::make()->danger()->title('A conversa não está fixada'));

    expect($mine->fresh()->isPinned())->toBeTrue()
        ->and($loose->fresh()->isPinned())->toBeFalse();
});

it('tells on a tap who pinned the card of someone else', function () {
    $conversation = ($this->card)('Carla Exemplo', ($this->pinnedBy)($this->other));

    Livewire::test(Atendimento::class)
        ->assertSeeHtml('wire:click="showPinOwner('.$conversation->id.')"')
        ->call('showPinOwner', $conversation->id)
        ->assertNotified(Notification::make()->info()->title('Fixada por Bia Souza')->body('Só quem fixou pode desafixar.'));
});

it('refuses with a notification to unpin what someone else pinned', function () {
    $conversation = ($this->card)('Ana Exemplo', ($this->pinnedBy)($this->other));

    Livewire::test(Atendimento::class)
        ->call('togglePin', $conversation->id, false)
        ->assertNotified(Notification::make()->danger()->title('Só quem fixou pode desafixar'));

    expect($conversation->fresh()->isPinned())->toBeTrue();
});

it('shows the pin of each card in its state, in both views and in the column of the AI', function (BoardView $view) {
    app(SetBoardSettings::class)->handle($this->me, $view);
    $off = ($this->card)('Ana Exemplo');
    $mine = ($this->card)('Bruno Exemplo', ($this->pinnedBy)($this->me));
    $others = ($this->card)('Carla Exemplo', ($this->pinnedBy)($this->other));
    $withAi = ($this->card)('Davi Exemplo', [], $this->sdr);

    Livewire::test(Atendimento::class)
        ->assertSeeHtml('data-pin="off" data-pin-card="'.$off->id.'"')
        ->assertSeeHtml('aria-label="Fixar Ana Exemplo"')
        ->assertSeeHtml('wire:click="togglePin('.$off->id.', true)"')
        ->assertSeeHtml('data-pin="mine" data-pin-card="'.$mine->id.'"')
        ->assertSeeHtml('aria-label="Desafixar Bruno Exemplo"')
        ->assertSeeHtml('wire:click="togglePin('.$mine->id.', false)"')
        ->assertSeeHtml('data-pin="other" data-pin-card="'.$others->id.'"')
        ->assertSeeHtml('aria-label="Fixada por Bia Souza"')
        ->assertDontSeeHtml('wire:click="togglePin('.$others->id.',')
        ->assertSeeHtml('data-pin="off" data-pin-card="'.$withAi->id.'"');
})->with([BoardView::Stages, BoardView::Team]);

it('lets the Super Admin unpin the card someone else pinned, saying who pinned', function () {
    $admin = loginAsSuperAdmin();
    $conversation = ($this->card)('Carla Exemplo', ($this->pinnedBy)($this->other));

    Livewire::actingAs($admin)->test(Atendimento::class)
        ->assertSeeHtml('data-pin="mine" data-pin-card="'.$conversation->id.'"')
        ->assertSeeHtml('aria-label="Desafixar Carla Exemplo (fixada por Bia Souza)"')
        ->call('togglePin', $conversation->id, false);

    expect($conversation->fresh()->isPinned())->toBeFalse();
});

it('says a card is pinned without a name when who pinned no longer exists, and anyone unpins it', function () {
    $conversation = ($this->card)('Carla Exemplo', ['pinned_at' => now(), 'pinned_by_user_id' => null]);

    Livewire::test(Atendimento::class)
        ->assertSeeHtml('data-pin="mine" data-pin-card="'.$conversation->id.'"')
        ->assertSeeHtml('aria-label="Desafixar Carla Exemplo"')
        ->call('togglePin', $conversation->id, false);

    expect($conversation->fresh()->isPinned())->toBeFalse();
});

it('marks the pinned card and highlights it when nothing else does', function () {
    ($this->card)('Ana Exemplo');
    ($this->card)('Bruno Exemplo', ($this->pinnedBy)($this->me));

    $html = Livewire::test(Atendimento::class)->html();

    expect(substr_count($html, 'data-pinned'))->toBe(1)
        ->and($html)->toContain('ring-amber-400');
});
