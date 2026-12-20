<?php

use App\Enums\ContactEmailAlert;
use App\Filament\Pages\Chat;
use App\Livewire\EmailAlertsBell;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\Conversation;
use App\Support\EmailAlertCounter;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-11-27 12:00:00');
    loginAsAttendant();
    $this->alert = function (array $contact = [], array $email = [], ?ContactEmailAlert $kind = ContactEmailAlert::SuspectedTypo) {
        $contact = Contact::factory()->create(['name' => 'Ana Exemplo', ...$contact]);
        $conversation = Conversation::factory()->for($contact)->create();

        return ContactEmail::factory()->for($contact)->create([
            'alert' => $kind,
            'alert_conversation_id' => $conversation->id,
            ...$email,
        ]);
    };
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('shows nothing without alerts', function () {
    Livewire::test(EmailAlertsBell::class)
        ->assertSet('count', 0)
        ->assertDontSeeHtml('data-email-alerts');
});

it('counts and lists the alerts, oldest first, each opening the Chat', function () {
    $new = ($this->alert)(['name' => 'Bia Exemplo'], ['email' => 'bia@gmial.com', 'created_at' => now()]);
    $old = ($this->alert)(['name' => 'Ana Exemplo'], ['email' => 'ana@exemplo.com', 'created_at' => now()->subHour()], ContactEmailAlert::OtherContact);

    Livewire::test(EmailAlertsBell::class)
        ->assertSet('count', 2)
        ->assertSeeHtml('data-email-alerts')
        ->assertSee('E-mails a conferir')
        ->assertSeeInOrder(['Ana Exemplo', 'ana@exemplo.com', 'Já está em outro contato', 'Bia Exemplo', 'bia@gmial.com', 'Parece erro de digitação'])
        ->assertSeeHtml(e(Chat::getUrl(['conversa' => $old->alert_conversation_id])))
        ->assertSeeHtml(e(Chat::getUrl(['conversa' => $new->alert_conversation_id])));
});

it('does not count reviewed, removed, history or alertless emails', function () {
    ($this->alert)([], ['reviewed_at' => now()]);
    ($this->alert)([], ['removed_at' => now()]);
    ($this->alert)([], ['alert_conversation_id' => null]);
    ContactEmail::factory()->for(Contact::factory()->create())->create();

    expect(EmailAlertCounter::count())->toBe(0);
    Livewire::test(EmailAlertsBell::class)->assertSet('count', 0);
});

it('does not count contacts in the trash or in simulation', function () {
    ($this->alert)()->contact->delete();
    ($this->alert)(['is_simulation' => true]);
    ($this->alert)(['name' => 'Real Exemplo']);

    Livewire::test(EmailAlertsBell::class)
        ->assertSet('count', 1)
        ->assertSee('Real Exemplo');
});

it('recounts on a conversation change', function () {
    $component = Livewire::test(EmailAlertsBell::class)->assertSet('count', 0);

    ($this->alert)();

    $component->dispatch('echo-private:atendimento.principal,.conversation.changed')->assertSet('count', 1);
});

it('opens the list across the screen on the phone and under the icon on the computer', function () {
    ($this->alert)();

    Livewire::test(EmailAlertsBell::class)
        ->assertSeeHtml('fixed inset-x-4')
        ->assertSeeHtml('lg:absolute lg:inset-x-auto lg:end-0');
});
