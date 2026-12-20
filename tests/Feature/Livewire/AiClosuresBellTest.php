<?php

use App\Filament\Pages\Chat;
use App\Livewire\AiClosuresBell;
use App\Models\Contact;
use App\Models\Conversation;
use App\Support\AiClosureCounter;
use Livewire\Livewire;

it('renders the number of unreviewed AI closures', function () {
    loginAsAttendant();
    Conversation::factory()->closedByAi()->create();
    Conversation::factory()->closedByAi()->create();

    Livewire::test(AiClosuresBell::class)
        ->assertSet('count', 2)
        ->assertSee('2')
        ->assertViewHas('chatUrl', Chat::getUrl(['aba' => 'fechados', 'fechadas' => 'ia']));
});

it('recounts when a conversation is closed by the AI', function () {
    loginAsAttendant();
    Conversation::factory()->closedByAi()->create();
    Conversation::factory()->closedByAi()->create();

    $component = Livewire::test(AiClosuresBell::class)->assertSee('2');

    Conversation::factory()->closedByAi()->create();

    $component->dispatch('echo-private:atendimento.principal,.conversation.closed-by-ai')
        ->assertSet('count', 3)
        ->assertSee('3');
});

it('shows no badge when there is nothing to review', function () {
    loginAsAttendant();

    Livewire::test(AiClosuresBell::class)
        ->assertSet('count', 0)
        ->assertDontSeeHtml('fi-badge');
});

it('does not count conversations of the simulator closed by the AI', function () {
    loginAsAttendant();
    Conversation::factory()->closedByAi()->create();
    Conversation::factory()->closedByAi()->simulation()->for(Contact::factory()->simulation())->create();

    expect(AiClosureCounter::count())->toBe(1);

    Livewire::test(AiClosuresBell::class)->assertSet('count', 1);
});
