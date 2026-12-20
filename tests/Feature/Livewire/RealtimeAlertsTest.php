<?php

use App\Actions\Atendimento\RecordInboundMessage;
use App\Enums\NotifyScope;
use App\Filament\Pages\Chat;
use App\Livewire\RealtimeAlerts;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Livewire\Livewire;

it('renders the counter and the alert preferences of the user', function () {
    $user = loginAsAttendant();
    $user->forceFill(['notify_scope' => NotifyScope::All, 'sound_enabled' => false])->save();
    Conversation::factory()->assignedTo($user)->create(['unread_count' => 1]);

    Livewire::test(RealtimeAlerts::class)
        ->assertSet('count', 1)
        ->assertViewHas('userId', $user->id)
        ->assertViewHas('scope', 'all')
        ->assertViewHas('sound', false)
        ->assertViewHas('browserNotifications', true)
        ->assertViewHas('chatUrl', Chat::getUrl());
});

it('recounts when a lead writes', function () {
    $user = loginAsAttendant();
    $conversation = Conversation::factory()->assignedTo($user)->create();

    $component = Livewire::test(RealtimeAlerts::class)->assertSet('count', 0);
    app(RecordInboundMessage::class)->handle($conversation, 'oi');

    $component->dispatch('echo-private:atendimento.principal,.message.received', ['conversation_id' => $conversation->id])
        ->assertSet('count', 1);
});

it('is mounted on every panel page', function () {
    loginAsAttendant();

    $this->get('/admin/atendimento')->assertOk()->assertSeeLivewire(RealtimeAlerts::class);
});

it('keeps trying to unlock the sound until the browser lets it play', function () {
    loginAsAttendant();

    Livewire::test(RealtimeAlerts::class)
        ->assertDontSeeHtml("addEventListener('pointerdown', unlock, { once: true })")
        ->assertSeeHtml("removeEventListener('pointerdown', unlock)");
});

it('renders the stage ids of the user and refreshes them on recount', function () {
    $user = loginAsAttendant();
    $stage = Stage::factory()->create();
    $other = Stage::factory()->create();
    $user->stages()->attach($stage);

    $component = Livewire::test(RealtimeAlerts::class)
        ->assertSet('stageIds', [$stage->id])
        ->assertViewHas('stageIds', [$stage->id]);

    $user->stages()->attach($other);
    $component->call('recount')->assertSet('stageIds', [$stage->id, $other->id]);
});

it('recounts and refreshes the stage ids when the people of a stage change in real time', function () {
    $user = loginAsAttendant();
    $user->forceFill(['notify_scope' => NotifyScope::Mine])->save();
    $mine = Stage::factory()->create();
    $theirs = Stage::factory()->create();
    $user->stages()->attach($mine);
    User::factory()->create()->stages()->attach($theirs);
    Conversation::factory()->for($theirs)->create(['unread_count' => 1]);

    $component = Livewire::test(RealtimeAlerts::class)->assertSet('stageIds', [$mine->id])->assertSet('count', 0);

    $user->stages()->attach($theirs);
    $this->actingAs($user->fresh()); // the next request resolves the user again

    $component->dispatch('echo-private:atendimento.principal,.stages.changed')
        ->assertSet('stageIds', [$mine->id, $theirs->id])
        ->assertSet('count', 1);
});
