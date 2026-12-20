<?php

use App\Filament\Pages\Chat;
use App\Livewire\AiReplyFailuresBell;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Support\AiReplyFailureCounter;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-11-23 12:00:00');
    config(['services.n8n.ai_name' => 'Zeta']);
    loginAsAttendant();
    $this->sdr = Stage::factory()->handledByAi()->create();
    $this->failed = fn (string $name, int $minutes) => Conversation::factory()->for($this->sdr)
        ->for(Contact::factory()->create(['name' => $name]))
        ->awaitingReplySince(now()->subMinutes($minutes))
        ->aiReplyFailed()
        ->create();
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('shows nothing when the AI left nobody waiting', function () {
    Livewire::test(AiReplyFailuresBell::class)
        ->assertSet('count', 0)
        ->assertDontSeeHtml('data-ai-reply-failures');
});

it('counts and lists the conversations, oldest wait first, each opening the Chat', function () {
    $recent = ($this->failed)('Bia Exemplo', 8);
    $old = ($this->failed)('Ana Exemplo', 47);

    Livewire::test(AiReplyFailuresBell::class)
        ->assertSet('count', 2)
        ->assertSeeHtml('data-ai-reply-failures')
        ->assertSeeInOrder(['Ana Exemplo', 'esperando há 47 min', 'Bia Exemplo', 'esperando há 8 min'])
        ->assertSeeHtml(e(Chat::getUrl(['conversa' => $old->id])))
        ->assertSeeHtml(e(Chat::getUrl(['conversa' => $recent->id])))
        ->assertDontSee('e mais');
});

it('shows long waits in hours and days', function () {
    ($this->failed)('Ana Exemplo', 3 * 60 + 5);
    ($this->failed)('Bia Exemplo', 2 * 24 * 60 + 10);

    Livewire::test(AiReplyFailuresBell::class)
        ->assertSeeInOrder(['Bia Exemplo', 'esperando há 2 dias', 'Ana Exemplo', 'esperando há 3 h']);
});

it('recounts on a conversation change', function () {
    $component = Livewire::test(AiReplyFailuresBell::class)->assertSet('count', 0);

    ($this->failed)('Ana Exemplo', 12);

    $component->dispatch('echo-private:atendimento.principal,.conversation.changed')->assertSet('count', 1);
    expect(AiReplyFailureCounter::count())->toBe(1);
});

it('opens the list across the screen on the phone and under the icon on the computer', function () {
    ($this->failed)('Ana Exemplo', 12);

    // Below lg the icon sits mid-bar: a panel anchored to it ran past the left edge of the screen.
    Livewire::test(AiReplyFailuresBell::class)
        ->assertSeeHtml('fixed inset-x-4')
        ->assertSeeHtml('lg:absolute lg:inset-x-auto lg:end-0');
});
