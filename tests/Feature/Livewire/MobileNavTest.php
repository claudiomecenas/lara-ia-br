<?php

use App\Filament\Pages\Atendimento;
use App\Filament\Pages\Chat;
use App\Filament\Resources\Contacts\ContactResource;
use App\Livewire\MobileNav;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Livewire\Attributes\On;
use Livewire\Livewire;

beforeEach(function () {
    loginAsAttendant();
});

it('renders the four destinations', function () {
    Livewire::test(MobileNav::class)
        ->assertSeeHtml('data-mobile-nav')
        ->assertSeeInOrder(['Atendimento', 'Chat', 'Contatos', 'Mais'])
        ->assertSeeHtml('href="'.e(Atendimento::getUrl()).'"')
        ->assertSeeHtml('href="'.e(Chat::getUrl()).'"')
        ->assertSeeHtml('href="'.e(ContactResource::getUrl()).'"');
});

it('shows the pending count on Chat', function () {
    Conversation::factory()->count(3)->create();

    Livewire::test(MobileNav::class)->assertSeeHtml('data-mobile-nav-pending="3"');
});

it('hides the pending badge when nothing is pending', function () {
    Livewire::test(MobileNav::class)->assertDontSeeHtml('data-mobile-nav-pending');
});

it('leaves simulations out of the pending count', function () {
    Conversation::factory()->create();
    Conversation::factory()->simulation()->create();

    Livewire::test(MobileNav::class)->assertSeeHtml('data-mobile-nav-pending="1"');
});

it('refreshes the count when a conversation changes', function () {
    $component = Livewire::test(MobileNav::class)->assertDontSeeHtml('data-mobile-nav-pending');

    Conversation::factory()->create();

    $component->call('refreshCounts')->assertSeeHtml('data-mobile-nav-pending="1"');
});

it('listens to the real-time channel, the reconnection and local updates', function () {
    $listeners = collect((new ReflectionMethod(MobileNav::class, 'refreshCounts'))->getAttributes(On::class))
        ->map(fn (ReflectionAttribute $attribute) => $attribute->getArguments()[0])
        ->all();

    expect($listeners)->toEqualCanonicalizing([
        'echo-private:{tenantChannel},.conversation.changed',
        'echo-private:{tenantChannel},.stages.changed',
        'lara-realtime-reconnected',
        'conversation-updated',
    ]);
});

it('opens the full menu from the last item', function () {
    Livewire::test(MobileNav::class)->assertSeeHtml('$store.sidebar.open()');
});

it('marks the current page', function () {
    $this->get(Chat::getUrl())->assertOk()->assertSee('data-mobile-nav-current="chat"', false);
    $this->get(Atendimento::getUrl())->assertOk()->assertSee('data-mobile-nav-current="atendimento"', false);
    $this->get(ContactResource::getUrl())->assertOk()->assertSee('data-mobile-nav-current="contatos"', false);
});

it('follows the stages of the person', function () {
    $user = loginAsAttendant();
    $mine = Stage::factory()->create();
    $theirs = Stage::factory()->create();
    $user->stages()->attach($mine);
    User::factory()->create()->stages()->attach($theirs);
    Conversation::factory()->for($mine)->create();
    Conversation::factory()->for($theirs)->count(2)->create();

    Livewire::actingAs($user->fresh())->test(MobileNav::class)->assertSeeHtml('data-mobile-nav-pending="1"');
});

it('recounts when the people of a stage change in real time', function () {
    $user = loginAsAttendant();
    $mine = Stage::factory()->create();
    $theirs = Stage::factory()->create();
    $user->stages()->attach($mine);
    User::factory()->create()->stages()->attach($theirs);
    Conversation::factory()->for($theirs)->count(2)->create();

    $component = Livewire::actingAs($user->fresh())->test(MobileNav::class)->assertDontSeeHtml('data-mobile-nav-pending');

    $user->stages()->attach($theirs);
    $this->actingAs($user->fresh()); // the next request resolves the user again

    $component->dispatch('echo-private:atendimento.principal,.stages.changed')->assertSeeHtml('data-mobile-nav-pending="2"');
});
