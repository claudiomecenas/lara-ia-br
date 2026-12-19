<?php

use App\Actions\Contacts\ContactActionNotAllowed;
use App\Actions\Contacts\RemoveContactPhone;
use App\Events\ConversationChanged;
use App\Jobs\PushContactPhoneToLaraTransfer;
use App\Models\Contact;
use App\Models\ContactPhone;
use App\Models\Conversation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

beforeEach(fn () => Queue::fake());

it('removes the number and sends nothing to LaraTransfer', function () {
    $actor = loginAsManager();
    $contact = clientContact();
    $phone = ContactPhone::factory()->create(['contact_id' => $contact->id]);
    $kept = ContactPhone::factory()->create(['contact_id' => $contact->id]);
    Conversation::factory()->create(['contact_id' => $contact->id]);
    Event::fake([ConversationChanged::class]);

    app(RemoveContactPhone::class)->handle($phone, $actor);

    expect(ContactPhone::find($phone->id))->toBeNull()
        ->and(ContactPhone::find($kept->id))->not->toBeNull()
        ->and($contact->refresh()->laratransfer_phone_pending_at)->toBeNull();
    Queue::assertNotPushed(PushContactPhoneToLaraTransfer::class);
    Event::assertDispatched(ConversationChanged::class);
});

it('refuses while a LaraTransfer correction is pending', function () {
    $actor = loginAsManager();
    $contact = clientContact(['laratransfer_phone_pending_at' => now()]);
    $phone = ContactPhone::factory()->create(['contact_id' => $contact->id]);

    expect(fn () => app(RemoveContactPhone::class)->handle($phone, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Há uma correção pendente no LaraTransfer. Resolva antes de remover o número.');
    expect(ContactPhone::find($phone->id))->not->toBeNull();
});

it('refuses simulation and trashed contacts', function () {
    $actor = loginAsManager();
    $simulation = Contact::factory()->simulation()->create();
    $onSimulation = ContactPhone::factory()->create(['contact_id' => $simulation->id]);
    $trashed = Contact::factory()->create();
    $onTrashed = ContactPhone::factory()->create(['contact_id' => $trashed->id]);
    $trashed->delete();

    expect(fn () => app(RemoveContactPhone::class)->handle($onSimulation, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Contato de simulação não tem cadastro.')
        ->and(fn () => app(RemoveContactPhone::class)->handle($onTrashed, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Contato na lixeira: restaure antes de editar.');
});

it('needs the merge permission', function () {
    $actor = loginAsAttendant();
    $phone = ContactPhone::factory()->create();

    expect(fn () => app(RemoveContactPhone::class)->handle($phone, $actor))
        ->toThrow(AuthorizationException::class);
    expect(ContactPhone::find($phone->id))->not->toBeNull();
});
