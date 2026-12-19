<?php

use App\Enums\ContactEmailAlert;
use App\Enums\MarketingConsent;
use App\Livewire\Chat\ConversationThread;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\ContactPhone;
use App\Models\Conversation;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsAttendant();
    $this->contact = Contact::factory()->create(['name' => 'Ana Exemplo']);
    $this->conversation = Conversation::factory()->for($this->contact)->assignedTo($this->me)->create();
    $this->thread = fn (?Conversation $conversation = null) => Livewire::test(ConversationThread::class, ['conversationId' => ($conversation ?? $this->conversation)->id]);
});

it('opens and closes the profile panel, one panel at a time', function () {
    Conversation::factory()->for($this->contact)->closed()->create();

    ($this->thread)()
        ->assertSet('profileOpen', false)
        ->assertDontSeeHtml('<aside data-profile-panel')
        ->call('toggleHistory')
        ->assertSet('historyOpen', true)
        ->call('toggleProfile')
        ->assertSet('profileOpen', true)
        ->assertSet('historyOpen', false)
        ->assertSeeHtml('<aside data-profile-panel')
        ->assertDontSeeHtml('<aside data-history-panel')
        ->call('toggleHistory')
        ->assertSet('historyOpen', true)
        ->assertSet('profileOpen', false)
        ->call('toggleProfile')
        ->call('toggleProfile')
        ->assertSet('profileOpen', false)
        ->assertDontSeeHtml('<aside data-profile-panel');
});

it('starts closed on another conversation', function () {
    ($this->thread)()->call('toggleProfile')->assertSet('profileOpen', true);

    ($this->thread)(Conversation::factory()->assignedTo($this->me)->create())->assertSet('profileOpen', false);
});

it('lays the panel over the right half from lg and in place of the messages on phones', function () {
    $html = ($this->thread)()->call('toggleProfile')->html();

    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $class = (new DOMXPath($dom))->query('//aside[@data-profile-panel]')->item(0)?->getAttribute('class') ?? '';

    expect($class)
        ->toContain('lg:absolute lg:inset-y-0 lg:right-0 lg:z-20 lg:w-1/2')
        ->toContain('lg:border-l lg:shadow-xl')
        ->not->toContain('xl:static')
        ->and($html)
        ->toMatch('/data-message-area[^>]*class="[^"]*max-lg:hidden/')
        ->toContain('aria-label="Fechar cadastro"');
});

it('shows the toggle in the desktop header and in the phone details', function () {
    $html = ($this->thread)()->html();
    $desktop = substr($html, (int) strpos($html, 'data-thread-header="desktop"'));
    $details = substr($html, (int) strpos($html, 'data-thread-details'));

    expect($desktop)->toMatch('/<button[^>]*wire:click="toggleProfile"[^>]*data-profile-toggle/')
        ->and($desktop)->toContain('title="Cadastro do cliente"')
        ->and($details)->toContain('data-profile-toggle')
        ->and($html)->toContain('aria-pressed="false"');
});

it('has no toggle for a simulation contact', function () {
    $conversation = Conversation::factory()->for(Contact::factory()->simulation())->assignedTo($this->me)->create();

    expect(($this->thread)($conversation)->html())->not->toContain('data-profile-toggle');
});

it('marks the toggle with a dot', function (Closure $setup, ?string $dot) {
    $setup($this->contact, $this->conversation);

    $html = ($this->thread)()->html();

    if ($dot === null) {
        expect($html)->not->toContain('data-profile-dot');
    } else {
        expect($html)->toContain('data-profile-dot="'.$dot.'"')
            ->and($html)->not->toContain('data-profile-dot="'.($dot === 'alert' ? 'missing' : 'alert').'"');
    }
})->with([
    'no email: missing' => [fn () => null, 'missing'],
    'no email but refused: none' => [fn (Contact $c) => $c->update(['marketing_consent' => MarketingConsent::Refused]), null],
    'active email: none' => [fn (Contact $c) => ContactEmail::factory()->for($c)->create(), null],
    'pending alert: alert wins' => [fn (Contact $c, Conversation $conversation) => ContactEmail::factory()->for($c)->create([
        'email' => 'ana@gmial.com', 'alert' => ContactEmailAlert::SuspectedTypo, 'alert_conversation_id' => $conversation->id,
    ]), 'alert'],
    'alert from the history run: alert' => [function (Contact $c) {
        ContactEmail::factory()->for($c)->create();
        ContactEmail::factory()->for($c)->create(['alert' => ContactEmailAlert::OtherContact]);
    }, 'alert'],
    'primary registered in another contact: alert' => [function (Contact $c) {
        ContactEmail::factory()->for($c)->create();
        ContactPhone::factory()->for(Contact::factory())->create(['phone' => $c->phone]);
    }, 'alert'],
    'LaraTransfer conflict, holder side: alert' => [function (Contact $c) {
        ContactEmail::factory()->for($c)->create();
        $c->forceFill(['laratransfer_phone_conflict_contact_id' => Contact::factory()->create()->id])->save();
    }, 'alert'],
    'LaraTransfer conflict, other side: alert' => [function (Contact $c) {
        ContactEmail::factory()->for($c)->create();
        Contact::factory()->create()->forceFill(['laratransfer_phone_conflict_contact_id' => $c->id])->save();
    }, 'alert'],
    'reviewed alert: none' => [fn (Contact $c) => ContactEmail::factory()->for($c)->create(['alert' => ContactEmailAlert::OtherContact, 'reviewed_at' => now()]), null],
]);

it('refreshes the dot when the panel saves', function () {
    $thread = ($this->thread)();
    expect($thread->html())->toContain('data-profile-dot="missing"');

    ContactEmail::factory()->for($this->contact)->create();

    expect($thread->dispatch('contact-profile-saved')->html())->not->toContain('data-profile-dot');
});

it('closes the profile idempotently', function () {
    ($this->thread)()
        ->call('toggleProfile')
        ->call('closeProfile')
        ->assertSet('profileOpen', false)
        ->call('closeProfile')
        ->assertSet('profileOpen', false);
});

it('closes on Esc only when no other layer is open, before the layers handle the key', function () {
    $html = ($this->thread)()->call('toggleProfile')->html();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $aside = (new DOMXPath($dom))->query('//aside[@data-profile-panel]')->item(0);

    // Captured on the window: it runs before the emoji panel, the quick messages and the Filament modals close.
    $escape = $aside?->getAttribute('x-on:keydown.escape.window.capture') ?? '';

    expect($escape)->toContain('$wire.closeProfile()')->not->toContain('toggleProfile')
        ->and($aside?->getAttribute('x-data'))->toStartWith('{')->toEndWith('}')
        ->toContain('.fi-modal-open')
        ->toContain('[data-quick-panel]')
        ->toContain('[data-emoji-panel]')
        ->toContain('[data-merge-modal]')
        ->and($html)->toMatch('/<button[^>]*wire:click="closeProfile"[^>]*aria-label="Fechar cadastro"/');
});
