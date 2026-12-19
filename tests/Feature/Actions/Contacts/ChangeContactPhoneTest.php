<?php

use App\Actions\Contacts\ChangeContactPhone;
use App\Actions\Contacts\ContactActionNotAllowed;
use App\Enums\ContactPhoneKind;
use App\Enums\LaraTransferPhoneIssue;
use App\Enums\MessageType;
use App\Events\ConversationChanged;
use App\Jobs\PushContactPhoneToLaraTransfer;
use App\Models\Contact;
use App\Models\ContactPhone;
use App\Models\Conversation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

beforeEach(fn () => Queue::fake());

it('changes the primary phone and keeps the old one as a previous number', function () {
    $actor = loginAsManager();
    $contact = Contact::factory()->create(['phone' => '+5511988880000', 'wa_id' => '5511988880000']);
    expect($contact->uf)->toBe('SP');

    app(ChangeContactPhone::class)->handle($contact, '(67) 99111-0000', ContactPhoneKind::Previous, $actor);

    $contact->refresh();
    $old = $contact->phones()->sole();

    expect($contact->phone)->toBe('+5567991110000')
        ->and($contact->wa_id)->toBeNull()
        ->and($contact->uf)->toBe('MS')
        ->and($contact->inbound_cutoff_at)->not->toBeNull()
        ->and($old->phone)->toBe('+5511988880000')
        ->and($old->kind)->toBe(ContactPhoneKind::Previous)
        ->and($old->created_by_user_id)->toBe($actor->id);
});

it('keeps a UF chosen by the team', function () {
    $actor = loginAsManager();
    $contact = Contact::factory()->create(['phone' => '+5511988880000', 'uf' => 'RJ', 'uf_is_manual' => true]);

    app(ChangeContactPhone::class)->handle($contact, '+5567991110000', ContactPhoneKind::Other, $actor);

    expect($contact->refresh()->uf)->toBe('RJ')
        ->and($contact->phones()->sole()->kind)->toBe(ContactPhoneKind::Other);
});

it('closes the 24 h window of the open conversation and records the event', function () {
    $actor = loginAsManager();
    $contact = Contact::factory()->create(['phone' => '+5511988880000']);
    $open = Conversation::factory()->create(['contact_id' => $contact->id, 'last_inbound_at' => now()->subHour()]);
    $closed = Conversation::factory()->closed()->create(['contact_id' => $contact->id, 'last_inbound_at' => now()->subDays(3)]);
    Event::fake([ConversationChanged::class]);

    app(ChangeContactPhone::class)->handle($contact, '+5567991110000', ContactPhoneKind::Previous, $actor);

    expect($open->refresh()->last_inbound_at)->toBeNull()
        ->and($open->messages()->where('type', MessageType::Event)->sole()->body)
        ->toBe('Telefone do contato trocado para +55 (67) 99111-0000. A janela de 24 h recomeça quando o cliente escrever pelo número novo.')
        ->and($closed->refresh()->last_inbound_at)->not->toBeNull()
        ->and($closed->messages()->where('type', MessageType::Event)->exists())->toBeFalse();
    Event::assertDispatched(ConversationChanged::class);
});

it('records no event when the contact has no open conversation', function () {
    $actor = loginAsManager();
    $contact = Contact::factory()->create(['phone' => '+5511988880000']);
    $closed = Conversation::factory()->closed()->create(['contact_id' => $contact->id]);

    app(ChangeContactPhone::class)->handle($contact, '+5567991110000', ContactPhoneKind::Previous, $actor);

    expect($closed->messages()->where('type', MessageType::Event)->exists())->toBeFalse();
});

it('takes the new number out of the other numbers of a trashed contact', function () {
    $actor = loginAsManager();
    $contact = Contact::factory()->create(['phone' => '+5511988880000']);
    $trashed = Contact::factory()->create();
    ContactPhone::factory()->create(['contact_id' => $trashed->id, 'phone' => '+5567991110000']);
    $trashed->delete();

    app(ChangeContactPhone::class)->handle($contact, '+5567991110000', ContactPhoneKind::Previous, $actor);

    expect(ContactPhone::where('phone', '+5567991110000')->exists())->toBeFalse()
        ->and($contact->refresh()->phone)->toBe('+5567991110000');
});

it('moves the old primary to this contact when another contact had it registered', function () {
    $actor = loginAsManager();
    $contact = Contact::factory()->create(['phone' => '+5511988880000']);
    $other = Contact::factory()->create();
    ContactPhone::factory()->create(['contact_id' => $other->id, 'phone' => '+5511988880000', 'kind' => ContactPhoneKind::Other]);

    app(ChangeContactPhone::class)->handle($contact, '+5567991110000', ContactPhoneKind::Previous, $actor);

    $row = ContactPhone::where('phone', '+5511988880000')->sole();
    expect($row->contact_id)->toBe($contact->id)
        ->and($row->kind)->toBe(ContactPhoneKind::Previous);
});

it('opens the LaraTransfer correction for a client and sends it', function () {
    $actor = loginAsManager();
    $contact = clientContact(['phone' => '+5511988880000', 'laratransfer_phone_issue' => LaraTransferPhoneIssue::PhoneTaken]);

    app(ChangeContactPhone::class)->handle($contact, '+5567991110000', ContactPhoneKind::Previous, $actor);

    $contact->refresh();
    expect($contact->laratransfer_phone_pending_at)->not->toBeNull()
        ->and($contact->laratransfer_phone_issue)->toBeNull();
    Queue::assertPushed(PushContactPhoneToLaraTransfer::class, fn ($job) => $job->contactId === $contact->id);
});

it('sends nothing to LaraTransfer for a contact that is not a client', function () {
    $actor = loginAsManager();
    $contact = Contact::factory()->create(['phone' => '+5511988880000']);

    app(ChangeContactPhone::class)->handle($contact, '+5567991110000', ContactPhoneKind::Previous, $actor);

    expect($contact->refresh()->laratransfer_phone_pending_at)->toBeNull();
    Queue::assertNotPushed(PushContactPhoneToLaraTransfer::class);
});

it('refuses an invalid phone', function () {
    $actor = loginAsManager();
    $contact = Contact::factory()->create();

    expect(fn () => app(ChangeContactPhone::class)->handle($contact, '123', ContactPhoneKind::Previous, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Telefone inválido.');
});

it('refuses a number already on the contact', function (string $phone) {
    $actor = loginAsManager();
    $contact = Contact::factory()->create(['phone' => '+5511988880000']);
    ContactPhone::factory()->create(['contact_id' => $contact->id, 'phone' => '+5567991110000']);

    expect(fn () => app(ChangeContactPhone::class)->handle($contact, $phone, ContactPhoneKind::Previous, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Este número já está no cadastro.');
})->with(['primary' => '(11) 98888-0000', 'other number' => '+5567991110000']);

it('refuses the primary phone of another contact', function () {
    $actor = loginAsManager();
    $contact = Contact::factory()->create();
    Contact::factory()->create(['phone' => '+5567991110000']);

    expect(fn () => app(ChangeContactPhone::class)->handle($contact, '+5567991110000', ContactPhoneKind::Previous, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Este número já é de outro contato. Una os dois contatos.');
});

it('refuses the primary phone of a contact in the trash', function () {
    $actor = loginAsManager();
    $contact = Contact::factory()->create();
    Contact::factory()->create(['phone' => '+5567991110000'])->delete();

    expect(fn () => app(ChangeContactPhone::class)->handle($contact, '+5567991110000', ContactPhoneKind::Previous, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Este número é de um contato na lixeira. Restaure-o e una os dois contatos.');
    expect($contact->refresh()->phones()->exists())->toBeFalse();
});

it('refuses the primary phone of a simulation', function () {
    $actor = loginAsManager();
    $contact = Contact::factory()->create();
    $simulation = Contact::factory()->simulation()->create();

    expect(fn () => app(ChangeContactPhone::class)->handle($contact, $simulation->phone, ContactPhoneKind::Previous, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Este número é de uma simulação.');
});

it('refuses a number registered on another contact', function () {
    $actor = loginAsManager();
    $contact = Contact::factory()->create();
    $other = Contact::factory()->create(['name' => 'Ana Exemplo']);
    ContactPhone::factory()->create(['contact_id' => $other->id, 'phone' => '+5567991110000']);

    expect(fn () => app(ChangeContactPhone::class)->handle($contact, '+5567991110000', ContactPhoneKind::Previous, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Este número está registrado no cadastro de Ana Exemplo. Una os dois contatos.');
});

it('refuses simulation and trashed contacts', function () {
    $actor = loginAsManager();
    $simulation = Contact::factory()->simulation()->create();
    $trashed = Contact::factory()->create();
    $trashed->delete();

    expect(fn () => app(ChangeContactPhone::class)->handle($simulation, '+5567991110000', ContactPhoneKind::Previous, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Contato de simulação não tem cadastro.')
        ->and(fn () => app(ChangeContactPhone::class)->handle($trashed, '+5567991110000', ContactPhoneKind::Previous, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Contato na lixeira: restaure antes de editar.');
});

it('needs the merge permission', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create(['phone' => '+5511988880000']);

    expect(fn () => app(ChangeContactPhone::class)->handle($contact, '+5567991110000', ContactPhoneKind::Previous, $actor))
        ->toThrow(AuthorizationException::class);
    expect($contact->refresh()->phone)->toBe('+5511988880000');
});
