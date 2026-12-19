<?php

use App\Enums\ContactSource;
use App\Livewire\Chat\ConversationList;
use App\Models\Contact;
use App\Models\ContactPhone;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsAttendant();
    $this->other = User::factory()->create();
    $this->ai = Stage::factory()->handledByAi()->create();

    $this->mine = Conversation::factory()->assignedTo($this->me)
        ->for(Contact::factory()->state(['name' => 'Mariana Ativa', 'phone' => '+5511990000001']))->create();
    $this->othersOpen = Conversation::factory()->assignedTo($this->other)
        ->for(Contact::factory()->state(['name' => 'Rafael De Outro']))->create();
    $this->pending = Conversation::factory()
        ->for(Contact::factory()->state(['name' => 'Camila Pendente']))->create();
    $this->withAi = Conversation::factory()->for($this->ai)
        ->for(Contact::factory()->state(['name' => 'Bruno Com IA']))->create();
    $this->closed = Conversation::factory()->closed()
        ->for(Contact::factory()->state(['name' => 'Juliana Fechada']))->create();
});

it('shows my open conversations in Ativos by default', function () {
    Livewire::test(ConversationList::class)
        ->assertSee('Mariana Ativa')
        ->assertDontSee('Rafael De Outro')
        ->assertDontSee('Camila Pendente')
        ->assertDontSee('Bruno Com IA')
        ->assertDontSee('Juliana Fechada');
});

it('shows only pending conversations outside the ai stage in Pendentes', function () {
    Livewire::test(ConversationList::class)
        ->call('setTab', 'pendentes')
        ->assertSee('Camila Pendente')
        ->assertDontSee('Bruno Com IA')
        ->assertDontSee('Mariana Ativa');
});

it('shows closed conversations in Fechados', function () {
    Livewire::test(ConversationList::class)
        ->call('setTab', 'fechados')
        ->assertSee('Juliana Fechada')
        ->assertDontSee('Mariana Ativa');
});

it('counts active, pending and all open conversations', function () {
    $component = Livewire::test(ConversationList::class);

    expect($component->instance()->counts)->toBe(['ativos' => 1, 'pendentes' => 1, 'todas' => 4]);
});

it('falls back to Ativos for an unknown tab in the url', function () {
    Livewire::withQueryParams(['aba' => 'qualquer'])
        ->test(ConversationList::class)
        ->assertSee('Mariana Ativa')
        ->assertDontSee('Juliana Fechada');
});

it('searches by contact name or phone, ignoring case', function () {
    Conversation::factory()->assignedTo($this->me)
        ->for(Contact::factory()->state(['name' => 'Patrícia Lemos', 'phone' => '+5511990000004']))->create();

    Livewire::test(ConversationList::class)
        ->set('search', 'mariana')
        ->assertSee('Mariana Ativa')
        ->assertDontSee('Patrícia Lemos')
        ->set('search', '0004')
        ->assertSee('Patrícia Lemos')
        ->assertDontSee('Mariana Ativa');
});

it('announces the selected conversation', function () {
    Livewire::test(ConversationList::class)
        ->call('select', $this->mine->id)
        ->assertDispatched('conversation-selected', conversationId: $this->mine->id);
});

it('marks returning contacts in the list', function () {
    Conversation::factory()->for($this->mine->contact)->closed()->create(['opened_at' => now()->subDays(5)]);

    Livewire::test(ConversationList::class)
        ->assertSeeInOrder(['Mariana Ativa', 'Voltou · 1']);
});

it('shows every open conversation of any attendant in Todas', function () {
    Livewire::test(ConversationList::class)
        ->call('setTab', 'todas')
        ->assertSee('Mariana Ativa')
        ->assertSee('Rafael De Outro')
        ->assertSee('Camila Pendente')
        ->assertSee('Bruno Com IA')
        ->assertDontSee('Juliana Fechada');
});

it('keeps the tabs in order with Todas after Pendentes', function () {
    expect(ConversationList::TABS)->toBe(['ativos', 'pendentes', 'todas', 'fechados']);
});

it('highlights unread lead messages and ai hand-offs, but not unread messages with the ai', function () {
    $this->mine->forceFill(['unread_count' => 2])->save();
    $this->pending->forceFill(['handed_off_at' => now()])->save();
    $this->withAi->forceFill(['unread_count' => 3])->save();

    $html = Livewire::test(ConversationList::class)->call('setTab', 'todas')->html();

    expect(substr_count($html, 'data-attention="message"'))->toBe(1)
        ->and(substr_count($html, 'data-attention="handoff"'))->toBe(1)
        ->and($html)->toContain('Transferida pela Bela');
});

it('reloads when a conversation changes in real time', function () {
    $component = Livewire::test(ConversationList::class)->assertDontSee('Nova Lead');
    Conversation::factory()->assignedTo($this->me)->for(Contact::factory()->state(['name' => 'Nova Lead']))->create();

    $component->dispatch('echo-private:atendimento,.conversation.changed', ['conversation_id' => 1])
        ->assertSee('Nova Lead');
});

it('reloads the pending conversations when the people of a stage change in real time', function () {
    $this->me->stages()->attach(Stage::factory()->create());
    $this->other->stages()->attach($this->pending->stage_id);

    $component = Livewire::actingAs($this->me->fresh())->test(ConversationList::class)
        ->call('setTab', 'pendentes')
        ->assertDontSee('Camila Pendente');

    $this->me->stages()->attach($this->pending->stage_id);
    $this->actingAs($this->me->fresh()); // the next request resolves the user again

    $component->dispatch('echo-private:atendimento,.stages.changed')->assertSee('Camila Pendente');
    expect($component->instance()->counts['pendentes'])->toBe(1);
});

it('reloads after the real-time connection comes back', function () {
    $component = Livewire::test(ConversationList::class)->assertDontSee('Nova Lead');
    Conversation::factory()->assignedTo($this->me)->for(Contact::factory()->state(['name' => 'Nova Lead']))->create();

    $component->dispatch('lara-realtime-reconnected')->assertSee('Nova Lead');
});

it('polls only while disconnected from real time', function () {
    Livewire::test(ConversationList::class)
        ->assertDontSeeHtml('wire:poll')
        ->assertSeeHtml('window.laraRealtime?.connected');
});

it('filters the conversations closed by the ai in Fechados', function () {
    Conversation::factory()->closed()
        ->for(Contact::factory()->state(['name' => 'Otávio Fechado Pela IA']))
        ->create(['closed_by_ai' => true, 'closed_by_user_id' => null, 'ai_closure_reviewed_at' => null]);

    Livewire::withQueryParams(['aba' => 'fechados', 'fechadas' => 'bela'])
        ->test(ConversationList::class)
        ->assertSet('closedFilter', 'bela')
        ->assertSee('Otávio Fechado Pela IA')
        ->assertSee('Fechada pela Bela')
        ->assertDontSee('Juliana Fechada');

    Livewire::test(ConversationList::class)
        ->set('tab', 'fechados')
        ->set('closedFilter', 'bela')
        ->assertSee('Otávio Fechado Pela IA')
        ->assertDontSee('Juliana Fechada')
        ->call('toggleClosedFilter')
        ->assertSet('closedFilter', '')
        ->assertSee('Otávio Fechado Pela IA')
        ->assertSee('Juliana Fechada');
});

it('ignores the closed filter outside Fechados', function () {
    Livewire::test(ConversationList::class)
        ->set('closedFilter', 'bela')
        ->assertSee('Mariana Ativa');
});

it('shows the closed by the ai chip with the pending review count only in Fechados', function () {
    Conversation::factory()->closed()->count(2)
        ->create(['closed_by_ai' => true, 'closed_by_user_id' => null, 'ai_closure_reviewed_at' => null]);
    Conversation::factory()->closed()
        ->create(['closed_by_ai' => true, 'closed_by_user_id' => null, 'ai_closure_reviewed_at' => now()]);

    Livewire::test(ConversationList::class)
        ->assertDontSee('Fechadas pela Bela')
        ->call('setTab', 'fechados')
        ->assertSeeHtml('data-closed-filter-count="2"')
        ->assertSee('Fechadas pela Bela');
});

it('highlights the closed by the ai badge until the closure is reviewed', function () {
    Conversation::factory()->closed()
        ->for(Contact::factory()->state(['name' => 'Ana Revisada']))
        ->create(['closed_by_ai' => true, 'closed_by_user_id' => null, 'ai_closure_reviewed_at' => now()]);

    Livewire::test(ConversationList::class)
        ->call('setTab', 'fechados')
        ->assertSeeHtml('data-ai-closure="reviewed"')
        ->assertDontSeeHtml('data-ai-closure="pending"');

    Conversation::factory()->closed()
        ->create(['closed_by_ai' => true, 'closed_by_user_id' => null, 'ai_closure_reviewed_at' => null]);

    Livewire::test(ConversationList::class)
        ->call('setTab', 'fechados')
        ->assertSeeHtml('data-ai-closure="pending"');
});

it('never lists simulated conversations, open or closed', function () {
    Conversation::factory()->simulation()
        ->for(Contact::factory()->simulation()->state(['name' => 'Lead Simulado Aberto']))->create();
    Conversation::factory()->simulation()->closed()
        ->for(Contact::factory()->simulation()->state(['name' => 'Lead Simulado Fechado']))->create();

    $component = Livewire::test(ConversationList::class)
        ->call('setTab', 'todas')
        ->assertSee('Camila Pendente')
        ->assertDontSee('Lead Simulado Aberto');

    expect($component->instance()->counts)->toBe(['ativos' => 1, 'pendentes' => 1, 'todas' => 4]);

    $component->call('setTab', 'fechados')
        ->assertSee('Juliana Fechada')
        ->assertDontSee('Lead Simulado Fechado');
});

it('shows one row per lead in Fechados, with the lead\'s most recently closed conversation', function () {
    $contact = Contact::factory()->create(['name' => 'Helena Recorrente']);
    Conversation::factory()->closed()->for($contact)->create(['closed_at' => now()->subDays(9), 'last_message_preview' => 'primeira viagem']);
    $latest = Conversation::factory()->closed()->for($contact)->create(['closed_at' => now()->subDay(), 'last_message_preview' => 'terceira viagem']);
    Conversation::factory()->closed()->for($contact)->create(['closed_at' => now()->subDays(5), 'last_message_preview' => 'segunda viagem']);

    $component = Livewire::test(ConversationList::class)
        ->call('setTab', 'fechados')
        ->assertSee('terceira viagem')
        ->assertDontSee('primeira viagem')
        ->assertDontSee('segunda viagem');

    $rows = $component->instance()->conversations->where('contact_id', $contact->id);

    expect($rows)->toHaveCount(1)
        ->and($rows->first()->id)->toBe($latest->id);
});

it('tells how many closed conversations the lead has in Fechados, only when there is more than one', function () {
    $contact = Contact::factory()->create(['name' => 'Helena Recorrente']);
    Conversation::factory()->closed()->for($contact)->count(3)->create();
    Conversation::factory()->for($contact)->create();

    Livewire::test(ConversationList::class)
        ->call('setTab', 'fechados')
        ->assertSeeHtml('data-closed-count="3"')
        ->assertSee('3 conversas fechadas')
        ->assertDontSeeHtml('data-closed-count="1"')
        ->call('setTab', 'todas')
        ->assertDontSeeHtml('data-closed-count');
});

it('orders the leads in Fechados by the most recent closing', function () {
    $old = Contact::factory()->create(['name' => 'Fechou Antes']);
    Conversation::factory()->closed()->for($old)->create(['closed_at' => now()->subDays(3), 'last_message_at' => now()->subMinute()]);
    $recent = Contact::factory()->create(['name' => 'Fechou Depois']);
    Conversation::factory()->closed()->for($recent)->create(['closed_at' => now()->addMinute(), 'last_message_at' => now()->subDays(8)]);

    Livewire::test(ConversationList::class)
        ->call('setTab', 'fechados')
        ->assertSeeInOrder(['Fechou Depois', 'Juliana Fechada', 'Fechou Antes']);
});

it('keeps a lead in the closed by the ai filter when a later conversation was closed by the team', function () {
    $contact = Contact::factory()->create(['name' => 'Otávio Duas Vezes']);
    $byAi = Conversation::factory()->closedByAi()->for($contact)->create(['closed_at' => now()->subDays(4), 'last_message_preview' => 'fechada pela ia']);
    Conversation::factory()->closed()->for($contact)->create(['closed_at' => now()->subDay(), 'last_message_preview' => 'fechada pela equipe']);

    $component = Livewire::test(ConversationList::class)
        ->set('tab', 'fechados')
        ->assertSee('fechada pela equipe')
        ->assertDontSee('fechada pela ia')
        ->set('closedFilter', 'bela')
        ->assertSee('fechada pela ia')
        ->assertDontSee('fechada pela equipe');

    expect($component->instance()->conversations->pluck('id')->all())->toBe([$byAi->id]);
});

it('limits Fechados by leads, not by conversations', function () {
    $contact = Contact::factory()->create(['name' => 'Helena Recorrente']);
    Conversation::factory()->closed()->for($contact)->count(ConversationList::CLOSED_LIMIT)->create(['closed_at' => now()->addMinute()]);

    Livewire::test(ConversationList::class)
        ->call('setTab', 'fechados')
        ->assertSee('Helena Recorrente')
        ->assertSee('Juliana Fechada');
});

it('does not count the JetSales legacy among the closed conversations of the lead in Fechados', function () {
    $contact = Contact::factory()->create(['name' => 'Helena Recorrente']);
    Conversation::factory()->closed()->for($contact)->count(2)->create();
    Conversation::factory()->legacy()->for($contact)->count(3)->create();

    Livewire::test(ConversationList::class)
        ->call('setTab', 'fechados')
        ->assertSeeHtml('data-closed-count="2"')
        ->assertDontSeeHtml('data-closed-count="5"');
});

it('starts a conversation with a contact chosen in the Chat and opens it', function () {
    Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 5]);
    $contact = Contact::factory()->create(['name' => 'Helena Nova', 'phone' => '+5511999990123']);

    $component = Livewire::test(ConversationList::class)
        ->assertSee('Nova conversa')
        ->callAction('startConversation', ['contact_id' => $contact->id]);

    $conversation = Conversation::query()->where('contact_id', $contact->id)->firstOrFail();

    $component->assertDispatched('conversation-selected', conversationId: $conversation->id)
        ->assertSet('tab', 'ativos')
        ->assertSee('Helena Nova');

    expect($conversation->assigned_user_id)->toBe($this->me->id);
});

it('opens the existing conversation of the contact chosen in the Chat, in the tab that shows it', function () {
    $component = Livewire::test(ConversationList::class)
        ->callAction('startConversation', ['contact_id' => $this->othersOpen->contact_id]);

    $component->assertDispatched('conversation-selected', conversationId: $this->othersOpen->id)
        ->assertSet('tab', 'todas');

    expect(Conversation::query()->where('contact_id', $this->othersOpen->contact_id)->count())->toBe(1);
});

/**
 * The "+" of the contact field, inside the "Nova conversa" dialog.
 *
 * @return array<int, TestAction>
 */
function newContactInDialog(): array
{
    return [
        TestAction::make('startConversation'),
        TestAction::make('createOption')->schemaComponent('contact_id'),
    ];
}

it('registers a new contact from the Nova conversa dialog and opens a conversation with it', function () {
    Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 5]);

    $component = Livewire::test(ConversationList::class)
        ->callAction(newContactInDialog(), [
            'name' => 'Rita Exemplo',
            'phone' => '11 98888-0001',
            'email' => 'Rita@Exemplo.test',
        ])
        ->assertHasNoFormErrors();

    $contact = Contact::query()->where('phone', '+5511988880001')->firstOrFail();

    expect($contact->name)->toBe('Rita Exemplo')
        ->and($contact->email)->toBe('rita@exemplo.test')
        ->and($contact->source)->toBe(ContactSource::Manual);

    $component->callMountedAction();

    $conversation = Conversation::query()->where('contact_id', $contact->id)->firstOrFail();

    $component->assertDispatched('conversation-selected', conversationId: $conversation->id)
        ->assertSet('tab', 'ativos');

    expect($conversation->assigned_user_id)->toBe($this->me->id);
});

it('refuses in the dialog a phone that already belongs to a contact', function (string $kind, string $message) {
    $existing = match ($kind) {
        'live' => Contact::factory()->create(['phone' => '+5511988880002']),
        'trashed' => tap(Contact::factory()->create(['phone' => '+5511988880002']))->delete(),
        'simulation' => Contact::factory()->simulation()->create(['phone' => '+5511988880002']),
    };
    $before = Contact::withTrashed()->count();

    $component = Livewire::test(ConversationList::class)
        ->callAction(newContactInDialog(), ['name' => 'Rita Exemplo', 'phone' => '(11) 98888-0002'])
        ->assertHasFormErrors(['phone']);

    expect($component->errors()->all())->toContain($message);

    expect(Contact::withTrashed()->count())->toBe($before)
        ->and($existing->fresh()?->trashed())->toBe($kind === 'trashed');
})->with([
    'live contact' => ['live', 'Já existe um contato com este telefone.'],
    'contact in the trash' => ['trashed', 'Este telefone é de um contato na lixeira; restaure-o'],
    'simulator contact' => ['simulation', 'Este telefone é reservado ao simulador da Bela.'],
]);

it('validates name and phone of the new contact in the dialog', function () {
    $before = Contact::withTrashed()->count();

    Livewire::test(ConversationList::class)
        ->callAction(newContactInDialog(), ['name' => '', 'phone' => '123'])
        ->assertHasFormErrors(['name', 'phone']);

    expect(Contact::withTrashed()->count())->toBe($before);
});

it('registers the new contact of the dialog without e-mail', function () {
    Livewire::test(ConversationList::class)
        ->callAction(newContactInDialog(), ['name' => 'Rita Exemplo', 'phone' => '+55 11 98888-0003', 'email' => ''])
        ->assertHasNoFormErrors();

    expect(Contact::query()->where('phone', '+5511988880003')->firstOrFail()->email)->toBeNull();
});

it('hides the new contact option from who cannot create contacts', function () {
    Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'create' && ($arguments[0] ?? null) === Contact::class ? false : null);

    Livewire::test(ConversationList::class)
        ->assertActionHidden(newContactInDialog());
});

it('finds contacts to start a conversation by name without accents and by phone, never from the trash or the simulator', function () {
    $helena = Contact::factory()->create(['name' => 'Héléna Árvore', 'phone' => '+5511999990123']);
    $trashed = Contact::factory()->create(['name' => 'Helena Lixeira']);
    $trashed->delete();
    Contact::factory()->simulation()->create(['name' => 'Helena Simulada']);

    $list = Livewire::test(ConversationList::class)->instance();

    expect(array_keys($list->contactOptions('helena arv')))->toBe([$helena->id])
        ->and($list->contactOptions('helena arv')[$helena->id])->toBe('Héléna Árvore · +55 (11) 99999-0123')
        ->and(array_keys($list->contactOptions('99999-0123')))->toBe([$helena->id])
        ->and($list->contactOptions('h'))->toBe([]);
});

it('the Pendentes tab lists only the stages of the user', function () {
    $mine = Stage::factory()->create();
    $theirs = Stage::factory()->create();
    $this->me->stages()->attach($mine);
    User::factory()->create()->stages()->attach($theirs);
    Conversation::factory()->for($mine)->for(Contact::factory()->state(['name' => 'Lead Da Minha Etapa']))->create();
    Conversation::factory()->for($theirs)->for(Contact::factory()->state(['name' => 'Lead Da Etapa Alheia']))->create();

    Livewire::actingAs($this->me->fresh())->test(ConversationList::class)
        ->call('setTab', 'pendentes')
        ->assertSee('Lead Da Minha Etapa')
        ->assertDontSee('Lead Da Etapa Alheia')
        ->assertSee('Camila Pendente');
});

it('the Pendentes number follows the same rule', function () {
    $mine = Stage::factory()->create();
    $theirs = Stage::factory()->create();
    $this->me->stages()->attach($mine);
    User::factory()->create()->stages()->attach($theirs);
    Conversation::factory()->for($mine)->create();
    Conversation::factory()->for($theirs)->create();

    $component = Livewire::actingAs($this->me->fresh())->test(ConversationList::class);

    // Camila (default stage, nobody linked) + the one of my stage
    expect($component->instance()->counts['pendentes'])->toBe(2);
});

it('Ativos, Todas and Fechados do not change with the stages of the user', function () {
    $before = Livewire::test(ConversationList::class)->instance()->counts;

    $this->me->stages()->attach(Stage::factory()->create());

    $after = Livewire::actingAs($this->me->fresh())->test(ConversationList::class);

    expect($after->instance()->counts['ativos'])->toBe($before['ativos'])
        ->and($after->instance()->counts['todas'])->toBe($before['todas']);
    $after->call('setTab', 'todas')->assertSee('Rafael De Outro')->assertSee('Camila Pendente');
    $after->call('setTab', 'fechados')->assertSee('Juliana Fechada');
});

it('finds a contact to start a conversation by one of its other numbers', function () {
    $bianca = Contact::factory()->create(['name' => 'Bianca Exemplo', 'phone' => '+5511988880000']);
    ContactPhone::factory()->for($bianca)->create(['phone' => '+5567991110000']);
    $trashed = Contact::factory()->create(['name' => 'Na Lixeira', 'phone' => '+5511988880009']);
    ContactPhone::factory()->for($trashed)->create(['phone' => '+5567991110009']);
    $trashed->delete();

    $list = Livewire::test(ConversationList::class)->instance();

    expect(array_keys($list->contactOptions('99111-0000')))->toBe([$bianca->id])
        ->and($list->contactOptions('99111-0009'))->toBe([]);
});

it('searches the list by one of the other numbers of the contact, still inside the tab', function () {
    ContactPhone::factory()->for($this->mine->contact)->create(['phone' => '+5567991110000']);
    $elsewhere = Conversation::factory()->assignedTo($this->other)
        ->for(Contact::factory()->state(['name' => 'Rita Alheia', 'phone' => '+5511990000077']))->create();
    ContactPhone::factory()->for($elsewhere->contact)->create(['phone' => '+5567991110077']);

    Livewire::test(ConversationList::class)
        ->set('search', '67991110')
        ->assertSee('Mariana Ativa')
        ->assertDontSee('Rita Alheia');
});
