<?php

use App\Actions\Contacts\ContactActionNotAllowed;
use App\Actions\Contacts\RetryLaraTransferPhonePush;
use App\Enums\LaraTransferPhoneIssue;
use App\Jobs\PushContactPhoneToLaraTransfer;
use App\Models\Contact;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Queue;

beforeEach(fn () => Queue::fake());

it('sends the pending correction again and clears the issue', function () {
    $actor = loginAsManager();
    $contact = clientContact([
        'laratransfer_phone_pending_at' => now()->subDay(),
        'laratransfer_phone_issue' => LaraTransferPhoneIssue::Unavailable,
    ]);

    $this->travel(1)->minutes();
    app(RetryLaraTransferPhonePush::class)->handle($contact, $actor);

    $contact->refresh();
    expect($contact->laratransfer_phone_issue)->toBeNull()
        ->and($contact->laratransfer_phone_pending_at->isAfter(now()->subMinute()))->toBeTrue();
    Queue::assertPushed(PushContactPhoneToLaraTransfer::class, fn ($job) => $job->contactId === $contact->id);
});

it('refuses a contact without a pending correction', function () {
    $actor = loginAsManager();
    $contact = clientContact();

    expect(fn () => app(RetryLaraTransferPhonePush::class)->handle($contact, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Este contato não tem correção pendente no LaraTransfer.');
    Queue::assertNotPushed(PushContactPhoneToLaraTransfer::class);
});

it('refuses simulation and trashed contacts', function () {
    $actor = loginAsManager();
    $simulation = Contact::factory()->simulation()->create();
    $trashed = clientContact(['laratransfer_phone_pending_at' => now()]);
    $trashed->delete();

    expect(fn () => app(RetryLaraTransferPhonePush::class)->handle($simulation, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Contato de simulação não tem cadastro.')
        ->and(fn () => app(RetryLaraTransferPhonePush::class)->handle($trashed, $actor))
        ->toThrow(ContactActionNotAllowed::class, 'Contato na lixeira: restaure antes de editar.');
});

it('needs the merge permission', function () {
    $actor = loginAsAttendant();
    $contact = clientContact(['laratransfer_phone_pending_at' => now()]);

    expect(fn () => app(RetryLaraTransferPhonePush::class)->handle($contact, $actor))
        ->toThrow(AuthorizationException::class);
    Queue::assertNotPushed(PushContactPhoneToLaraTransfer::class);
});
