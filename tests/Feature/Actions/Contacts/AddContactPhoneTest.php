<?php

use App\Actions\Contacts\AddContactPhone;
use App\Actions\Contacts\ContactActionNotAllowed;
use App\Enums\ContactPhoneKind;
use App\Events\ConversationChanged;
use App\Jobs\PushContactPhoneToLaraTransfer;
use App\Models\Contact;
use App\Models\ContactPhone;
use App\Models\Conversation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

beforeEach(fn () => Queue::fake());

it('registers another number, canonical, without touching the primary', function () {
    $actor = loginAsManager();
    $contact = Contact::factory()->create(['phone' => '+5511988880000', 'wa_id' => '5511988880000']);
    Conversation::factory()->create(['contact_id' => $contact->id]);
    Event::fake([ConversationChanged::class]);

    $row = app(AddContactPhone::class)->handle($contact, '(67) 99111-0000', ContactPhoneKind::Other, $actor);

    expect($row->contact_id)->toBe($contact->id)
        ->and($row->phone)->toBe('+5567991110000')
        ->and($row->kind)->toBe(ContactPhoneKind::Other)
        ->and($row->created_by_user_id)->toBe($actor->id)
        ->and($contact->refresh()->phone)->toBe('+5511988880000')
        ->and($contact->wa_id)->toBe('5511988880000')
        ->and($contact->inbound_cutoff_at)->toBeNull();
    Event::assertDispatched(ConversationChanged::class);
});

it('takes the number out of the other numbers of a trashed contact', function () {
    $actor = loginAsManager();
    $contact = Contact::factory()->create();
    $trashed = Contact::factory()->create();
    ContactPhone::factory()->create(['contact_id' => $trashed->id, 'phone' => '+5567991110000']);
    $trashed->delete();

    $row = app(AddContactPhone::class)->handle($contact, '+5567991110000', ContactPhoneKind::Previous, $actor);

    expect(ContactPhone::where('phone', '+5567991110000')->sole()->id)->toBe($row->id)
        ->and($row->contact_id)->toBe($contact->id);
});

it('opens the LaraTransfer correction for a client and sends it', function () {
    $actor = loginAsManager();
    $contact = clientContact();

    app(AddContactPhone::class)->handle($contact, '+5567991110000', ContactPhoneKind::Other, $actor);

    expect($contact->refresh()->laratransfer_phone_pending_at)->not->toBeNull();
    Queue::assertPushed(PushContactPhoneToLaraTransfer::class, fn ($job) => $job->contactId === $contact->id);
});

it('sends nothing to LaraTransfer for a contact that is not a client', function () {
    $actor = loginAsManager();
    $contact = Contact::factory()->create();

    app(AddContactPhone::class)->handle($contact, '+5567991110000', ContactPhoneKind::Other, $actor);

    expect($contact->refresh()->laratransfer_phone_pending_at)->toBeNull();
    Queue::assertNotPushed(PushContactPhoneToLaraTransfer::class);
});

it('refuses an invalid phone', function () {
    $actor = loginAsManager();
    $contact = Contact::factory()->create();

    expect(fn () => app(AddContactPhone::class)->handle($contact, 'abc', ContactPhoneKind::Other, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Telefone inválido.');
});

it('refuses a number already on the contact', function (string $phone) {
    $actor = loginAsManager();
    $contact = Contact::factory()->create(['phone' => '+5511988880000']);
    ContactPhone::factory()->create(['contact_id' => $contact->id, 'phone' => '+5567991110000']);

    expect(fn () => app(AddContactPhone::class)->handle($contact, $phone, ContactPhoneKind::Other, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Este número já está no cadastro.');
})->with(['primary' => '+5511988880000', 'other number' => '(67) 99111-0000']);

it('refuses a number of another contact', function (Closure $setUp, string $message) {
    $actor = loginAsManager();
    $contact = Contact::factory()->create();
    $phone = $setUp();

    expect(fn () => app(AddContactPhone::class)->handle($contact, $phone, ContactPhoneKind::Other, $actor))
        ->toThrow(ContactActionNotAllowed::class, $message);
    expect($contact->phones()->exists())->toBeFalse();
})->with([
    'primary of another contact' => [
        fn () => Contact::factory()->create(['phone' => '+5567991110000'])->phone,
        'Este número já é de outro contato. Una os dois contatos.',
    ],
    'primary of a trashed contact' => [
        function () {
            $trashed = Contact::factory()->create(['phone' => '+5567991110000']);
            $trashed->delete();

            return $trashed->phone;
        },
        'Este número é de um contato na lixeira. Restaure-o e una os dois contatos.',
    ],
    'primary of a simulation' => [
        fn () => Contact::factory()->simulation()->create()->phone,
        'Este número é de uma simulação.',
    ],
    'registered on another contact' => [
        function () {
            $other = Contact::factory()->create(['name' => 'Ana Exemplo']);

            return ContactPhone::factory()->create(['contact_id' => $other->id, 'phone' => '+5567991110000'])->phone;
        },
        'Este número está registrado no cadastro de Ana Exemplo. Una os dois contatos.',
    ],
]);

it('refuses simulation and trashed contacts', function () {
    $actor = loginAsManager();
    $simulation = Contact::factory()->simulation()->create();
    $trashed = Contact::factory()->create();
    $trashed->delete();

    expect(fn () => app(AddContactPhone::class)->handle($simulation, '+5567991110000', ContactPhoneKind::Other, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Contato de simulação não tem cadastro.')
        ->and(fn () => app(AddContactPhone::class)->handle($trashed, '+5567991110000', ContactPhoneKind::Other, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Contato na lixeira: restaure antes de editar.');
});

it('needs the merge permission', function () {
    $actor = loginAsAttendant();
    $contact = Contact::factory()->create();

    expect(fn () => app(AddContactPhone::class)->handle($contact, '+5567991110000', ContactPhoneKind::Other, $actor))
        ->toThrow(AuthorizationException::class);
    expect($contact->phones()->exists())->toBeFalse();
});
