<?php

use App\Livewire\Chat\ConversationList;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Filament\Notifications\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsAttendant();
    $this->other = User::factory()->create(['name' => 'Bia Souza']);
    $this->stage = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    $this->card = fn (string $name, array $attributes = [], ?User $assignee = null): Conversation => Conversation::factory()
        ->for($this->stage)
        ->assignedTo($assignee ?? $this->me)
        ->for(Contact::factory()->state(['name' => $name]))
        ->create($attributes);
    $this->pinnedBy = fn (User $user): array => ['pinned_at' => now(), 'pinned_by_user_id' => $user->id];
});

it('keeps the pinned conversations on top of the list, whatever arrived later', function (string $tab) {
    ($this->card)('Ana Antiga Fixada', [...($this->pinnedBy)($this->other), 'last_message_at' => now()->subDays(3)]);
    ($this->card)('Bruno Recente', ['last_message_at' => now()->subMinute()]);
    ($this->card)('Carla Fixada', [...($this->pinnedBy)($this->me), 'last_message_at' => now()->subDay()]);
    ($this->card)('Davi Anterior', ['last_message_at' => now()->subHours(2)]);

    Livewire::test(ConversationList::class)
        ->call('setTab', $tab)
        ->assertSeeInOrder(['Carla Fixada', 'Ana Antiga Fixada', 'Bruno Recente', 'Davi Anterior']);
})->with(['ativos', 'todas']);

it('keeps the pinned conversations on top in Pendentes', function () {
    $pending = fn (string $name, array $attributes): Conversation => Conversation::factory()->for($this->stage)
        ->for(Contact::factory()->state(['name' => $name]))->create($attributes);
    $pending('Ana Antiga Fixada', [...($this->pinnedBy)($this->me), 'last_message_at' => now()->subDays(3)]);
    $pending('Bruno Recente', ['last_message_at' => now()->subMinute()]);

    Livewire::test(ConversationList::class)
        ->call('setTab', 'pendentes')
        ->assertSeeInOrder(['Ana Antiga Fixada', 'Bruno Recente']);
});

it('keeps the pinned conversations on top while searching', function () {
    ($this->card)('Ana Exemplo Fixada', [...($this->pinnedBy)($this->me), 'last_message_at' => now()->subDays(3)]);
    ($this->card)('Bruno Exemplo', ['last_message_at' => now()->subMinute()]);

    Livewire::test(ConversationList::class)
        ->set('search', 'Exemplo')
        ->assertSeeInOrder(['Ana Exemplo Fixada', 'Bruno Exemplo']);
});

it('pins and unpins with the icon of the card in the Chat', function () {
    $conversation = ($this->card)('Ana Exemplo');

    $component = Livewire::test(ConversationList::class)
        ->assertSeeHtml('wire:click="togglePin('.$conversation->id.', true)"')
        ->call('togglePin', $conversation->id, true)
        ->assertSeeHtml('wire:click="togglePin('.$conversation->id.', false)"');

    expect($conversation->fresh()->isPinned())->toBeTrue()
        ->and($conversation->fresh()->pinned_by_user_id)->toBe($this->me->id);

    $component->call('togglePin', $conversation->id, false);

    expect($conversation->fresh()->isPinned())->toBeFalse();
});

it('shows the pin of each conversation in its state', function () {
    $off = ($this->card)('Ana Exemplo');
    $mine = ($this->card)('Bruno Exemplo', ($this->pinnedBy)($this->me));
    $others = ($this->card)('Carla Exemplo', ($this->pinnedBy)($this->other));

    Livewire::test(ConversationList::class)
        ->assertSeeHtml('data-pin="off" data-pin-card="'.$off->id.'"')
        ->assertSeeHtml('aria-label="Fixar Ana Exemplo"')
        ->assertSeeHtml('data-pin="mine" data-pin-card="'.$mine->id.'"')
        ->assertSeeHtml('aria-label="Desafixar Bruno Exemplo"')
        ->assertSeeHtml('data-pin="other" data-pin-card="'.$others->id.'"')
        ->assertSeeHtml('aria-label="Fixada por Bia Souza"')
        ->assertDontSeeHtml('wire:click="togglePin('.$others->id.',');
});

it('refuses with a notification what the pin cannot do', function () {
    $others = ($this->card)('Ana Exemplo', ($this->pinnedBy)($this->other));
    $mine = ($this->card)('Bruno Exemplo', ($this->pinnedBy)($this->me));
    $loose = ($this->card)('Carla Exemplo');

    Livewire::test(ConversationList::class)
        ->call('togglePin', $others->id, false)
        ->assertNotified(Notification::make()->danger()->title('Só quem fixou pode desafixar'))
        ->call('togglePin', $mine->id, true)
        ->assertNotified(Notification::make()->danger()->title('A conversa já está fixada'))
        ->call('togglePin', $loose->id, false)
        ->assertNotified(Notification::make()->danger()->title('A conversa não está fixada'));

    expect($others->fresh()->isPinned())->toBeTrue()
        ->and($mine->fresh()->isPinned())->toBeTrue()
        ->and($loose->fresh()->isPinned())->toBeFalse();
});

it('tells on a tap who pinned the conversation of someone else', function () {
    $conversation = ($this->card)('Carla Exemplo', ($this->pinnedBy)($this->other));

    Livewire::test(ConversationList::class)
        ->assertSeeHtml('wire:click="showPinOwner('.$conversation->id.')"')
        ->call('showPinOwner', $conversation->id)
        ->assertNotified(Notification::make()->info()->title('Fixada por Bia Souza')->body('Só quem fixou pode desafixar.'));
});

it('has no pin in Fechados, neither the button nor the mark', function () {
    $closed = Conversation::factory()->for($this->stage)->closed()
        ->for(Contact::factory()->state(['name' => 'Elisa Exemplo']))->create();
    $closed->forceFill(['pinned_at' => now()])->saveQuietly();

    Livewire::test(ConversationList::class)
        ->call('setTab', 'fechados')
        ->assertSee('Elisa Exemplo')
        ->assertDontSeeHtml('data-pin=')
        ->assertDontSeeHtml('data-pinned');
});

it('keeps the pin out of the button that opens the conversation', function () {
    ($this->card)('Ana Exemplo');

    $html = Livewire::test(ConversationList::class)->html();
    $opener = substr($html, (int) strpos($html, 'wire:click="select('));
    $opener = substr($opener, 0, (int) strpos($opener, '</button>'));

    // A button inside a button is invalid markup: the browser would cut the card in two.
    expect($opener)->not->toContain('data-pin=');
});
