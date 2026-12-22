<?php

use App\Enums\MessageType;
use App\Filament\Resources\Conversations\Pages\CreateConversation;
use App\Filament\Resources\Conversations\Pages\EditConversation;
use App\Filament\Resources\Conversations\Pages\ListConversations;
use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use App\Support\Ai\AiSettings;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;

beforeEach(fn () => loginAsAttendant());

it('lists conversations', function () {
    $conversations = Conversation::factory()->count(2)->create();

    Livewire::test(ListConversations::class)
        ->assertOk()
        ->assertCanSeeTableRecords($conversations);
});

it('creates a conversation at the end of the stage', function () {
    $stage = Stage::factory()->create();
    $contact = Contact::factory()->create();
    $user = User::factory()->create();
    Conversation::factory()->for($stage)->create();

    Livewire::test(CreateConversation::class)
        ->fillForm([
            'contact_id' => $contact->id,
            'stage_id' => $stage->id,
            'assigned_user_id' => $user->id,
            'last_message_preview' => 'Olá, preciso de ajuda',
            'unread_count' => 2,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas(Conversation::class, [
        'contact_id' => $contact->id,
        'stage_id' => $stage->id,
        'assigned_user_id' => $user->id,
        'position' => 1,
        'unread_count' => 2,
    ]);
});

it('requires contact and stage', function () {
    Livewire::test(CreateConversation::class)
        ->fillForm(['contact_id' => null, 'stage_id' => null])
        ->call('create')
        ->assertHasFormErrors(['contact_id' => 'required', 'stage_id' => 'required']);
});

it('closes a conversation from the table with reason and summary', function () {
    $conversation = Conversation::factory()->create();
    $reason = ClosingReason::factory()->create(['name' => 'Sem resposta']);

    Livewire::test(ListConversations::class)
        ->callAction(TestAction::make('close')->table($conversation), data: [
            'closing_reason_id' => $reason->id,
            'summary' => 'Cliente não respondeu.',
        ])
        ->assertHasNoFormErrors();

    $conversation->refresh();
    expect($conversation->closed_at)->not->toBeNull()
        ->and($conversation->closing_reason_id)->toBe($reason->id)
        ->and($conversation->summary)->toBe('Cliente não respondeu.')
        ->and($conversation->messages()->where('type', MessageType::Event)->value('body'))->toEndWith(': Sem resposta');
});

it('requires reason and summary to close from the table', function () {
    Livewire::test(ListConversations::class)
        ->callAction(TestAction::make('close')->table(Conversation::factory()->create()), data: [
            'closing_reason_id' => null,
            'summary' => '',
        ])
        ->assertHasFormErrors(['closing_reason_id' => 'required', 'summary' => 'required']);
});

it('hides the close action on closed conversations', function () {
    Livewire::test(ListConversations::class)
        ->assertActionHidden(TestAction::make('close')->table(Conversation::factory()->closed()->create()));
});

it('filters by stage', function () {
    $stage = Stage::factory()->create();
    $inStage = Conversation::factory()->for($stage)->create();
    $other = Conversation::factory()->create();

    Livewire::test(ListConversations::class)
        ->filterTable('stage_id', $stage->id)
        ->assertCanSeeTableRecords([$inStage])
        ->assertCanNotSeeTableRecords([$other]);
});

it('shows the open or closed state in the table', function () {
    $open = Conversation::factory()->create();
    $closed = Conversation::factory()->closed()->create();

    Livewire::test(ListConversations::class)
        ->assertTableColumnFormattedStateSet('closed_at', 'Aberta', $open)
        ->assertTableColumnFormattedStateSet('closed_at', 'Fechada', $closed);
});

it('requires the unread count', function () {
    Livewire::test(CreateConversation::class)
        ->fillForm([
            'contact_id' => Contact::factory()->create()->id,
            'stage_id' => Stage::factory()->create()->id,
            'unread_count' => null,
        ])
        ->call('create')
        ->assertHasFormErrors(['unread_count' => 'required']);
});

it('shows and filters the closing reason', function () {
    $reason = ClosingReason::factory()->create(['name' => 'Contratou']);
    $closed = Conversation::factory()->closed()->create(['closing_reason_id' => $reason->id]);
    $other = Conversation::factory()->closed()->create();

    Livewire::test(ListConversations::class)
        ->assertTableColumnFormattedStateSet('closingReason.name', 'Contratou', $closed)
        ->filterTable('closing_reason_id', $reason->id)
        ->assertCanSeeTableRecords([$closed])
        ->assertCanNotSeeTableRecords([$other]);
});

it('refuses to create a second open conversation for the same contact', function () {
    $contact = Contact::factory()->create();
    Conversation::factory()->for($contact)->create();

    Livewire::test(CreateConversation::class)
        ->fillForm([
            'contact_id' => $contact->id,
            'stage_id' => Stage::factory()->create()->id,
            'unread_count' => 0,
        ])
        ->call('create')
        ->assertNotified('O contato já tem uma conversa aberta');

    expect(Conversation::query()->where('contact_id', $contact->id)->count())->toBe(1);
});

it('refuses to create a conversation in the stage of the AI while the AI is stopped', function () {
    turnAiOff();
    $contact = Contact::factory()->create();

    Livewire::test(CreateConversation::class)
        ->fillForm([
            'contact_id' => $contact->id,
            'stage_id' => Stage::factory()->handledByAi()->create()->id,
            'unread_count' => 0,
        ])
        ->call('create')
        ->assertNotified('A IA está parada: não é possível abrir a conversa na etapa da IA');

    expect(Conversation::query()->where('contact_id', $contact->id)->exists())->toBeFalse();
});

it('creates through OpenConversation, recording the opening event', function () {
    $contact = Contact::factory()->create();

    Livewire::test(CreateConversation::class)
        ->fillForm([
            'contact_id' => $contact->id,
            'stage_id' => Stage::factory()->create()->id,
            'unread_count' => 0,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $conversation = Conversation::query()->where('contact_id', $contact->id)->firstOrFail();
    expect($conversation->messages()->where('type', MessageType::Event)->value('body'))->toBe('Conversa aberta');
});

it('hides delete from attendants', function () {
    $conversation = Conversation::factory()->create();

    Livewire::test(EditConversation::class, ['record' => $conversation->getRouteKey()])
        ->assertActionHidden('delete');
});

it('hides bulk delete from attendants', function () {
    Conversation::factory()->create();

    Livewire::test(ListConversations::class)
        ->assertActionHidden(TestAction::make('delete')->table()->bulk());
});

it('shows the AI name as who closed the conversation', function () {
    loginAsAttendant();
    $byAi = Conversation::factory()->closed()->create(['closed_by_ai' => true, 'closed_by_user_id' => null, 'ai_closure_reviewed_at' => null]);
    $byUser = Conversation::factory()->closed()->create();

    Livewire::test(ListConversations::class)
        ->assertTableColumnFormattedStateSet('closedBy.name', AiSettings::name(), $byAi)
        ->assertTableColumnFormattedStateSet('closedBy.name', (string) $byUser->closedBy?->name, $byUser);
});

it('filters conversations closed by the AI', function () {
    loginAsAttendant();
    $byAi = Conversation::factory()->closed()->create(['closed_by_ai' => true, 'closed_by_user_id' => null, 'ai_closure_reviewed_at' => null]);
    $byUser = Conversation::factory()->closed()->create();

    Livewire::test(ListConversations::class)
        ->filterTable('closed_by_ai', true)
        ->assertCanSeeTableRecords([$byAi])
        ->assertCanNotSeeTableRecords([$byUser]);
});

it('does not list simulated conversations', function () {
    $real = Conversation::factory()->create();
    $simulated = Conversation::factory()->simulation()->for(Contact::factory()->simulation())->create();

    Livewire::test(ListConversations::class)
        ->assertCanSeeTableRecords([$real])
        ->assertCanNotSeeTableRecords([$simulated]);
});

it('does not offer trashed contacts when opening a conversation', function () {
    $trashed = Contact::factory()->create(['name' => 'Na Lixeira Exemplo']);
    $trashed->delete();
    $active = Contact::factory()->create(['name' => 'Ativo Exemplo']);

    // Read from the field, not from the HTML: the preloaded options are not always drawn with the page.
    Livewire::test(CreateConversation::class)
        ->assertFormFieldExists('contact_id', function (Select $field) use ($active, $trashed): bool {
            $options = $field->getOptions();

            return ($options[$active->id] ?? null) === 'Ativo Exemplo' && ! array_key_exists($trashed->id, $options);
        })
        ->assertDontSee('Na Lixeira Exemplo');
});

it('opens a closed conversation of a trashed contact', function () {
    $contact = Contact::factory()->create();
    $conversation = Conversation::factory()->closed()->for($contact)->create();
    $contact->delete();

    Livewire::test(EditConversation::class, ['record' => $conversation->getRouteKey()])
        ->assertOk();
});

it('notifies instead of failing when the contact is trashed right before the conversation is created', function () {
    $stage = Stage::factory()->create();
    $contact = Contact::factory()->create();
    $contact->delete();

    // The form validation already refuses trashed contacts; this is the race after it.
    $handle = new ReflectionMethod(CreateConversation::class, 'handleRecordCreation');

    expect(fn () => $handle->invoke(new CreateConversation, ['contact_id' => $contact->id, 'stage_id' => $stage->id]))
        ->toThrow(Halt::class);

    Notification::assertNotified('Restaure o contato antes de abrir uma conversa');
    expect(Conversation::count())->toBe(0);
});
