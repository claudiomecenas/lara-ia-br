<?php

use App\Actions\Contacts\AddContactEmail;
use App\Enums\ContactPhoneKind;
use App\Enums\LaraTransferClientType;
use App\Enums\LaraTransferPhoneIssue;
use App\Filament\Pages\Chat;
use App\Filament\Resources\Contacts\Pages\CreateContact;
use App\Filament\Resources\Contacts\Pages\EditContact;
use App\Filament\Resources\Contacts\Pages\ListContacts;
use App\Filament\Resources\Contacts\Widgets\ContactStats;
use App\Jobs\PushContactPhoneToLaraTransfer;
use App\Models\Contact;
use App\Models\ContactEmail;
use App\Models\ContactPhone;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use App\Support\LocalTime;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Filament\Tables\Filters\TrashedFilter;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;

beforeEach(fn () => loginAsAttendant());

it('lists contacts', function () {
    $contacts = Contact::factory()->count(2)->create();

    Livewire::test(ListContacts::class)
        ->assertOk()
        ->assertCanSeeTableRecords($contacts);
});

it('creates a contact', function () {
    Livewire::test(CreateContact::class)
        ->fillForm(['name' => 'Rafaela Ferreira', 'phone' => '+5511999990001'])
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas(Contact::class, ['name' => 'Rafaela Ferreira', 'phone' => '+5511999990001']);
});

it('normalizes the phone typed in the form', function () {
    Livewire::test(CreateContact::class)
        ->fillForm(['name' => 'Rafael Moura', 'phone' => '11 98765-4321'])
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas(Contact::class, ['name' => 'Rafael Moura', 'phone' => '+5511987654321']);
});

it('validates phone format and uniqueness, even when spelled differently', function (string $phone) {
    Contact::factory()->create(['phone' => '+5511999990002']);

    Livewire::test(CreateContact::class)
        ->fillForm(['name' => 'Alguém', 'phone' => $phone])
        ->call('create')
        ->assertHasFormErrors(['phone']);

    expect(Contact::query()->count())->toBe(1);
})->with([
    'too short' => ['123'],
    'letters' => ['telefone'],
    'duplicated canonical' => ['+5511999990002'],
    'duplicated local spelling' => ['(11) 99999-0002'],
]);

it('lets a contact keep its own phone when edited', function () {
    $contact = Contact::factory()->create(['name' => 'Antes', 'phone' => '+5511999990003']);

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->fillForm(['name' => 'Depois', 'phone' => '11 99999-0003'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($contact->refresh()->name)->toBe('Depois')
        ->and($contact->phone)->toBe('+5511999990003');
});

it('hides delete from attendants', function () {
    $contact = Contact::factory()->create();

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->assertActionHidden('delete');
});

it('tells that the phone belongs to a contact in the trash', function () {
    Contact::factory()->create(['phone' => '+5511999990009'])->delete();

    Livewire::test(CreateContact::class)
        ->fillForm(['name' => 'Alguém', 'phone' => '11 99999-0009'])
        ->call('create')
        ->assertHasFormErrors(['phone' => 'Este telefone é de um contato na lixeira; restaure-o']);
});

it('has the contact base columns and default sort by creation date', function () {
    $old = Contact::factory()->create(['created_at' => now()->subDays(3)]);
    $new = Contact::factory()->create(['created_at' => now()]);

    $test = Livewire::test(ListContacts::class);
    foreach (['name', 'phone', 'uf', 'email', 'source', 'created_at', 'conversations_count'] as $column) {
        $test->assertTableColumnExists($column);
    }
    $test->assertCanSeeTableRecords([$new, $old], inOrder: true);
});

it('shows Exterior or a dash in the state column', function () {
    $abroad = Contact::factory()->create(['phone' => '+14155550100']);
    $unknown = Contact::factory()->create(['phone' => '+5510999990000']);

    Livewire::test(ListContacts::class)
        ->assertTableColumnFormattedStateSet('uf', 'Exterior', $abroad)
        ->assertTableColumnFormattedStateSet('uf', '—', $unknown);
});

it('searches by email', function () {
    $bruna = Contact::factory()->create(['email' => 'bruna@exemplo.test']);
    $other = Contact::factory()->create(['email' => 'outro@exemplo.test']);

    Livewire::test(ListContacts::class)
        ->searchTable('bruna@exemplo.test')
        ->assertCanSeeTableRecords([$bruna])
        ->assertCanNotSeeTableRecords([$other]);
});

it('filters by state, abroad, source and creation period', function () {
    $sergipe = Contact::factory()->create(['phone' => '+5579999990001']);
    $paulista = Contact::factory()->create(['phone' => '+5511999990001']);
    $abroad = Contact::factory()->create(['phone' => '+14155550100']);

    Livewire::test(ListContacts::class)
        ->filterTable('uf', ['SE'])
        ->assertCanSeeTableRecords([$sergipe])
        ->assertCanNotSeeTableRecords([$paulista, $abroad])
        ->filterTable('uf', ['exterior'])
        ->assertCanSeeTableRecords([$abroad])
        ->assertCanNotSeeTableRecords([$sergipe, $paulista]);

    $jet = Contact::factory()->jetsales()->create();
    Livewire::test(ListContacts::class)
        ->filterTable('source', 'jetsales')
        ->assertCanSeeTableRecords([$jet])
        ->assertCanNotSeeTableRecords([$sergipe]);

    $old = Contact::factory()->create(['created_at' => '2026-01-10 12:00:00']);
    Livewire::test(ListContacts::class)
        ->filterTable('created_at', ['created_from' => '2026-01-01', 'created_until' => '2026-01-31'])
        ->assertCanSeeTableRecords([$old])
        ->assertCanNotSeeTableRecords([$sergipe]);
});

it('has no bulk delete', function () {
    Contact::factory()->create();

    Livewire::test(ListContacts::class)->assertTableBulkActionDoesNotExist('delete');
});

it('restores a contact from the trash', function () {
    loginAsAdministrator();
    $contact = Contact::factory()->create();
    $contact->delete();

    Livewire::test(ListContacts::class)
        ->assertCanNotSeeTableRecords([$contact])
        ->filterTable('trashed', false)
        ->assertCanSeeTableRecords([$contact])
        ->callAction(TestAction::make('restore')->table($contact));

    expect($contact->refresh()->trashed())->toBeFalse();
});

it('hides restore and delete from attendants', function () {
    $contact = Contact::factory()->create();
    $contact->delete();

    Livewire::test(ListContacts::class)
        ->filterTable('trashed', false)
        ->assertActionHidden(TestAction::make('restore')->table($contact));
});

it('refuses to trash a contact with an open conversation', function () {
    loginAsAdministrator();
    $contact = Contact::factory()->create();
    Conversation::factory()->for($contact)->create();

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->callAction('delete')
        ->assertNotified(Notification::make()->danger()->title('Feche a conversa antes de excluir o contato'));

    expect($contact->refresh()->trashed())->toBeFalse();
});

it('trashes a contact without open conversation', function () {
    loginAsAdministrator();
    $contact = Contact::factory()->create();

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->callAction('delete');

    expect($contact->refresh()->trashed())->toBeTrue();
});

it('saves a valid email lowercased and rejects an invalid one', function () {
    $contact = Contact::factory()->create();

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->fillForm(['email' => 'Bom.Dia@Exemplo.test'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($contact->refresh()->email)->toBe('bom.dia@exemplo.test');

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->fillForm(['email' => 'bom dia'])
        ->call('save')
        ->assertHasFormErrors(['email']);
});

it('shows the area code state, source and creation date on edit', function () {
    $contact = Contact::factory()->whatsapp()->create(['phone' => '+5579999990001']);

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->assertSee('Pelo DDD (SE)')
        ->assertSee('WhatsApp')
        ->assertSee((string) LocalTime::format($contact->created_at, 'd/m/Y'))
        ->assertFormFieldExists('uf');
});

it('searches by the digits of the formatted phone and still by name', function () {
    $ana = Contact::factory()->create(['name' => 'Ana Busca', 'phone' => '+5511987654321']);
    $other = Contact::factory()->create(['name' => 'Outro Nome', 'phone' => '+5521912345678']);

    Livewire::test(ListContacts::class)
        ->searchTable('98765-4321')
        ->assertCanSeeTableRecords([$ana])
        ->assertCanNotSeeTableRecords([$other])
        ->searchTable('(11) 98765')
        ->assertCanSeeTableRecords([$ana])
        ->assertCanNotSeeTableRecords([$other])
        ->searchTable('Outro Nome')
        ->assertCanSeeTableRecords([$other])
        ->assertCanNotSeeTableRecords([$ana]);
});

it('shows a trash sign and a restore action when editing a trashed contact', function () {
    loginAsAdministrator();
    $contact = Contact::factory()->create();
    $contact->delete();

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->assertSee('Este contato está na lixeira')
        ->assertActionVisible('restore')
        ->callAction('restore');

    expect($contact->refresh()->trashed())->toBeFalse();
});

it('does not show the trash sign or restore for a live contact', function () {
    loginAsAdministrator();
    $contact = Contact::factory()->create();

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->assertDontSee('Este contato está na lixeira')
        ->assertActionHidden('restore');
});

it('shows Exterior in the state field of a foreign contact on edit', function () {
    $contact = Contact::factory()->create(['phone' => '+14155550100']);

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->assertSee('Exterior');
});

it('shows 50 contacts per page by default and up to 200', function () {
    $table = Livewire::test(ListContacts::class)->instance()->getTable();

    expect($table->getDefaultPaginationPageOption())->toBe(50)
        ->and($table->getPaginationPageOptions())->toBe([50, 100, 200]);
});

it('starts a conversation with a contact from the list and goes to the Chat', function () {
    $me = loginAsAttendant();
    Stage::factory()->create(['name' => 'ATENDIMENTO']);
    $contact = Contact::factory()->create(['name' => 'Marina Exemplo']);

    Livewire::test(ListContacts::class)
        ->assertTableActionVisible('startConversation', $contact)
        ->callTableAction('startConversation', $contact)
        ->assertRedirect(Chat::getUrl(['conversa' => Conversation::query()->firstOrFail()->id, 'aba' => 'ativos']));

    $conversation = Conversation::query()->firstOrFail();

    expect($conversation->contact_id)->toBe($contact->id)
        ->and($conversation->assigned_user_id)->toBe($me->id);
});

it('goes to the open conversation of the contact instead of opening another, and hides the action in the trash', function () {
    loginAsAdministrator();
    $contact = Contact::factory()->create();
    $open = Conversation::factory()->for($contact)->assignedTo(User::factory()->create())->create();
    $trashed = Contact::factory()->create();
    $trashed->delete();

    Livewire::test(ListContacts::class)
        ->callTableAction('startConversation', $contact)
        ->assertRedirect(Chat::getUrl(['conversa' => $open->id, 'aba' => 'todas']));

    Livewire::test(ListContacts::class)
        ->filterTable(TrashedFilter::class, false)
        ->assertTableActionHidden('startConversation', $trashed);

    expect(Conversation::query()->count())->toBe(1);
});

it('shows the primary email with the count of the others', function () {
    $contact = Contact::factory()->create(['email' => 'ana@exemplo.com']);
    ContactEmail::factory()->create(['contact_id' => $contact->id, 'email' => 'ana2@exemplo.com']);

    Livewire::test(ListContacts::class)->assertSee('ana@exemplo.com +1');
});

it('filters contacts with and without an active email', function () {
    $with = Contact::factory()->create(['email' => null]);
    ContactEmail::factory()->create(['contact_id' => $with->id]);
    $without = Contact::factory()->create(['email' => null]);

    Livewire::test(ListContacts::class)
        ->filterTable('has_email', false)
        ->assertCanSeeTableRecords([$without])
        ->assertCanNotSeeTableRecords([$with])
        ->filterTable('has_email', true)
        ->assertCanSeeTableRecords([$with])
        ->assertCanNotSeeTableRecords([$without]);
});

it('counts in the email stat a contact whose email is only in the table', function () {
    $contact = Contact::factory()->create(['email' => null]);
    ContactEmail::factory()->create(['contact_id' => $contact->id]);
    Contact::factory()->create(['email' => null]);

    Livewire::test(ContactStats::class)->assertSeeInOrder(['Com e-mail', '1', '50% da base']);
});

it('saves the profile fields on edit', function () {
    $contact = Contact::factory()->create(['phone' => '+5511999990010']);

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->fillForm([
            'city' => 'Campinas', 'uf' => 'RJ', 'person_type' => 'person',
            'birthday' => '1990-05-20', 'marketing_consent' => 'granted',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $contact->refresh();
    expect($contact->city)->toBe('Campinas')
        ->and($contact->uf)->toBe('RJ')
        ->and($contact->uf_is_manual)->toBeTrue()
        ->and($contact->marketing_consent->value)->toBe('granted');
});

it('goes back to the area code UF when the UF is cleared', function () {
    $contact = Contact::factory()->create(['phone' => '+5511999990011', 'uf' => 'RJ', 'uf_is_manual' => true]);

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->assertFormSet(['uf' => 'RJ'])
        ->fillForm(['uf' => null])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($contact->refresh()->uf)->toBe('SP')->and($contact->uf_is_manual)->toBeFalse();
});

it('applies the profile fields typed on create', function () {
    Livewire::test(CreateContact::class)
        ->fillForm(['name' => 'Rafaela Lima', 'phone' => '+5511999990012', 'city' => 'Santos', 'uf' => 'MG'])
        ->call('create')
        ->assertHasNoFormErrors();

    $contact = Contact::query()->where('phone', '+5511999990012')->firstOrFail();
    expect($contact->city)->toBe('Santos')->and($contact->uf)->toBe('MG')->and($contact->uf_is_manual)->toBeTrue();
});

it('removes an email from the E-mails section and promotes the next one', function () {
    $contact = Contact::factory()->create(['email' => 'ana@exemplo.com']);
    $other = ContactEmail::factory()->create(['contact_id' => $contact->id, 'email' => 'ana2@exemplo.com']);
    $first = ContactEmail::query()->where('email', 'ana@exemplo.com')->firstOrFail();

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->assertSee('ana2@exemplo.com')
        ->call('removeEmail', $first->id);

    expect($first->refresh()->removed_at)->not->toBeNull()
        ->and($contact->refresh()->email)->toBe('ana2@exemplo.com')
        ->and($other->refresh()->removed_at)->toBeNull();
});

it('does not show the E-mails section on create', function () {
    Livewire::test(CreateContact::class)->assertDontSee('Remover');
});

it('shows the promoted email in the field after removing and keeps it on save', function () {
    $contact = Contact::factory()->create(['email' => 'ana@exemplo.com']);
    $other = ContactEmail::factory()->create(['contact_id' => $contact->id, 'email' => 'ana2@exemplo.com']);
    $first = ContactEmail::query()->where('email', 'ana@exemplo.com')->firstOrFail();

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->call('removeEmail', $first->id)
        ->assertSchemaStateSet(['email' => 'ana2@exemplo.com'])
        ->fillForm(['name' => 'Ana Depois'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($first->refresh()->removed_at)->not->toBeNull()
        ->and($contact->refresh()->email)->toBe('ana2@exemplo.com')
        ->and($contact->name)->toBe('Ana Depois')
        ->and($other->refresh()->removed_at)->toBeNull();
});

it('keeps an email harvested while the form was open when only the name changes', function () {
    $contact = Contact::factory()->create(['email' => null]);

    $page = Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->assertSchemaStateSet(['email' => null]);

    app(AddContactEmail::class)->handle($contact, User::query()->firstOrFail(), 'colhido@exemplo.com');

    $page->fillForm(['name' => 'Nome Novo'])
        ->call('save')
        ->assertHasNoFormErrors();

    $row = ContactEmail::query()->where('email', 'colhido@exemplo.com')->firstOrFail();
    expect($contact->refresh()->email)->toBe('colhido@exemplo.com')
        ->and($contact->name)->toBe('Nome Novo')
        ->and($row->removed_at)->toBeNull();
});

it('still writes the email when the person changed it', function () {
    $contact = Contact::factory()->create(['email' => 'velho@exemplo.com']);

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->fillForm(['email' => 'novo@exemplo.com'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($contact->refresh()->email)->toBe('novo@exemplo.com');
});

it('refuses to save a trashed contact and says to restore it first', function () {
    loginAsAdministrator();
    $contact = Contact::factory()->create(['name' => 'Na Lixeira']);
    $contact->delete();

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->fillForm(['name' => 'Outro Nome'])
        ->call('save')
        ->assertNotified('Contato na lixeira: restaure antes de editar.');

    expect($contact->refresh()->name)->toBe('Na Lixeira');
});

it('limits the city to 120 characters on the form', function () {
    $contact = Contact::factory()->create();

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->fillForm(['city' => str_repeat('a', 121)])
        ->call('save')
        ->assertHasFormErrors(['city']);
});

it('filters contacts by client and client type', function () {
    loginAsAttendant();

    $pf = Contact::factory()->laraTransferClient(1, LaraTransferClientType::PF)->create();
    $pj = Contact::factory()->laraTransferClient(1, LaraTransferClientType::PJ)->create();
    $other = Contact::factory()->create();

    Livewire::test(ListContacts::class)
        ->filterTable('client', true)
        ->assertCanSeeTableRecords([$pf, $pj])
        ->assertCanNotSeeTableRecords([$other])
        ->filterTable('client', false)
        ->assertCanSeeTableRecords([$other])
        ->assertCanNotSeeTableRecords([$pf, $pj])
        ->resetTableFilters()
        ->filterTable('client_type', ['PJ'])
        ->assertCanSeeTableRecords([$pj])
        ->assertCanNotSeeTableRecords([$pf, $other]);
});

it('locks the phone of a client for an attendant and ignores a forged value', function () {
    $client = clientContact(['name' => 'Cliente Travado', 'phone' => '+5511988880000']);

    Livewire::test(EditContact::class, ['record' => $client->getRouteKey()])
        ->assertFormFieldIsDisabled('phone')
        ->assertSee('Cliente do LaraTransfer: a gerência troca o telefone.')
        ->set('data.phone', '+5567991110000')
        ->set('data.name', 'Nome Novo')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($client->refresh()->phone)->toBe('+5511988880000')
        ->and($client->name)->toBe('Nome Novo')
        ->and(ContactPhone::query()->count())->toBe(0);
});

it('lets a manager change the phone of a client, keeping the old one and correcting the laratransfer', function () {
    Queue::fake();
    loginAsManager();
    $client = clientContact(['name' => 'Cliente Gerente', 'phone' => '+5511988880000']);

    Livewire::test(EditContact::class, ['record' => $client->getRouteKey()])
        ->assertFormFieldIsEnabled('phone')
        ->fillForm(['phone' => '67 99111-0000', 'name' => 'Cliente Renomeado'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($client->refresh()->phone)->toBe('+5567991110000')
        ->and($client->name)->toBe('Cliente Renomeado')
        ->and($client->laratransfer_phone_pending_at)->not->toBeNull()
        ->and($client->phones()->sole()->only(['phone', 'kind']))->toBe(['phone' => '+5511988880000', 'kind' => ContactPhoneKind::Previous]);

    Queue::assertPushed(PushContactPhoneToLaraTransfer::class, fn (PushContactPhoneToLaraTransfer $job): bool => $job->contactId === $client->id);
});

it('shows the action refusal and saves nothing when a manager types the number of another contact on a client', function () {
    Queue::fake();
    loginAsManager();
    Contact::factory()->create(['phone' => '+5567991110000']);
    $client = clientContact(['name' => 'Cliente Antes', 'phone' => '+5511988880000']);

    Livewire::test(EditContact::class, ['record' => $client->getRouteKey()])
        ->fillForm(['phone' => '+5567991110000', 'name' => 'Cliente Depois'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Este número já é de outro contato. Una os dois contatos.');

    expect($client->refresh()->phone)->toBe('+5511988880000')
        ->and($client->name)->toBe('Cliente Antes')
        ->and(ContactPhone::query()->count())->toBe(0);

    Queue::assertNothingPushed();
});

it('changes the phone of a contact that is not a client as before, without other numbers', function () {
    Queue::fake();
    $contact = Contact::factory()->create(['phone' => '+5511988880000']);

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->assertFormFieldIsEnabled('phone')
        ->fillForm(['phone' => '67 99111-0000'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($contact->refresh()->phone)->toBe('+5567991110000')
        ->and(ContactPhone::query()->count())->toBe(0);

    Queue::assertNothingPushed();
});

it('refuses one of the contact own other numbers as the phone of a contact that is not a client', function () {
    $contact = Contact::factory()->create(['phone' => '+5511988880000']);
    $other = ContactPhone::factory()->for($contact)->create(['phone' => '+5567991110000', 'kind' => ContactPhoneKind::Previous]);

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->fillForm(['phone' => '(67) 99111-0000'])
        ->call('save')
        ->assertHasFormErrors(['phone'])
        ->assertSee('Este número já está no cadastro.');

    expect($contact->refresh()->phone)->toBe('+5511988880000')
        ->and(ContactPhone::query()->whereKey($other->id)->where('contact_id', $contact->id)->where('phone', '+5567991110000')->exists())->toBeTrue();
});

it('lists the other numbers on edit, with add and remove only for who can merge', function () {
    $contact = Contact::factory()->create(['phone' => '+5511988880000']);
    ContactPhone::factory()->for($contact)->create(['phone' => '+5567991110000', 'kind' => ContactPhoneKind::Previous]);

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->assertSee('Outros números')
        ->assertSee('+55 (67) 99111-0000')
        ->assertSee('Número antigo')
        ->assertDontSee('Remover este número?')
        ->assertDontSee('Acrescentar número')
        ->assertActionDoesNotExist(TestAction::make('addPhone')->schemaComponent('other_phones'));

    loginAsManager();

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->assertSee('Remover este número?')
        ->assertSee('Acrescentar número')
        ->assertActionVisible(TestAction::make('addPhone')->schemaComponent('other_phones'));
});

it('adds and removes another number from the form', function () {
    Queue::fake();
    loginAsManager();
    $contact = Contact::factory()->create(['phone' => '+5511988880000']);

    $page = Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->callAction(TestAction::make('addPhone')->schemaComponent('other_phones'), ['phone' => '67 99111-0000'])
        ->assertHasNoFormErrors();

    $row = $contact->phones()->sole();
    expect($row->only(['phone', 'kind']))->toBe(['phone' => '+5567991110000', 'kind' => ContactPhoneKind::Other]);

    $page->call('removePhone', $row->id)->assertNotified('Número removido');

    expect($contact->phones()->count())->toBe(0);
});

it('keeps the add window open with the refusal when the number is of another contact', function () {
    loginAsManager();
    Contact::factory()->create(['phone' => '+5567991110000']);
    $contact = Contact::factory()->create(['phone' => '+5511988880000']);

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->callAction(TestAction::make('addPhone')->schemaComponent('other_phones'), ['phone' => '+5567991110000'])
        ->assertNotified('Este número já é de outro contato. Una os dois contatos.');

    expect($contact->phones()->count())->toBe(0);
});

it('shows the laratransfer pending strip with retry only for who can merge', function () {
    Queue::fake();
    $client = clientContact(['laratransfer_phone_pending_at' => now(), 'laratransfer_phone_issue' => LaraTransferPhoneIssue::PhoneTaken]);

    Livewire::test(EditContact::class, ['record' => $client->getRouteKey()])
        ->assertSee('Telefone pendente no LaraTransfer')
        ->assertSee('O número já é de outro cliente no LaraTransfer')
        ->assertDontSee('Tentar de novo');

    loginAsManager();

    Livewire::test(EditContact::class, ['record' => $client->getRouteKey()])
        ->assertSee('Tentar de novo')
        ->call('retryLaraTransfer')
        ->assertNotified('Correção enviada de novo ao LaraTransfer');

    Queue::assertPushed(PushContactPhoneToLaraTransfer::class);
});

it('warns about a possible duplicate with the other contact name and points to the Chat', function () {
    $carla = Contact::factory()->create(['name' => 'Carla Exemplo', 'phone' => '+5567991110000']);
    $contact = Contact::factory()->create(['phone' => '+5511988880000']);
    ContactPhone::factory()->for($carla)->create(['phone' => $contact->phone, 'kind' => ContactPhoneKind::Previous]);

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->assertSee('Possível duplicado')
        ->assertSee('Este número está registrado como número antigo de Carla Exemplo.')
        ->assertSee('Avise a gerência para unir os contatos.')
        ->assertDontSee('Abra a conversa do contato para unir.');

    loginAsManager();

    Livewire::test(EditContact::class, ['record' => $contact->getRouteKey()])
        ->assertSee('Este número está registrado como número antigo de Carla Exemplo.')
        ->assertSee('Abra a conversa do contato para unir.')
        ->assertDontSee('É a mesma pessoa: unir contatos');
});

it('searches contacts by another number too', function () {
    $ana = Contact::factory()->create(['name' => 'Ana Outro', 'phone' => '+5511988880000']);
    ContactPhone::factory()->for($ana)->create(['phone' => '+5567991110000']);
    $other = Contact::factory()->create(['name' => 'Bruno Nada', 'phone' => '+5521912345678']);

    Livewire::test(ListContacts::class)
        ->searchTable('99111-0000')
        ->assertCanSeeTableRecords([$ana])
        ->assertCanNotSeeTableRecords([$other]);
});

it('filters contacts with a pending phone at the laratransfer and possible duplicates', function () {
    $pending = clientContact(['laratransfer_phone_pending_at' => now()]);
    $holder = Contact::factory()->create();
    $conflicted = clientContact(['laratransfer_client_id' => 8]);
    $conflicted->forceFill(['laratransfer_phone_conflict_contact_id' => $holder->id])->save();
    $plain = Contact::factory()->create();

    Livewire::test(ListContacts::class)
        ->filterTable('laratransfer_phone_pending')
        ->assertCanSeeTableRecords([$pending])
        ->assertCanNotSeeTableRecords([$holder, $conflicted, $plain])
        ->resetTableFilters()
        ->filterTable('possible_duplicate')
        ->assertCanSeeTableRecords([$holder, $conflicted])
        ->assertCanNotSeeTableRecords([$pending, $plain]);
});
