<?php

use App\Enums\ContactEmailSource;
use App\Enums\ContactSource;
use App\Enums\LaraTransferClientType;
use App\Models\Contact;

it('splits contacts by LaraTransfer client and traveled scopes', function () {
    Contact::factory()->create();
    Contact::factory()->laraTransferClient(0)->create();
    Contact::factory()->laraTransferClient(2, LaraTransferClientType::PJ)->create();

    expect(Contact::query()->client()->count())->toBe(2)
        ->and(Contact::query()->notClient()->count())->toBe(1)
        ->and(Contact::query()->traveled()->count())->toBe(1)
        ->and(Contact::query()->notTraveled()->count())->toBe(1);

    $traveled = Contact::query()->traveled()->firstOrFail();
    expect($traveled->laratransfer_client_type)->toBe(LaraTransferClientType::PJ)
        ->and($traveled->laratransfer_synced_at)->not->toBeNull();
});

it('labels the client types', function () {
    expect(LaraTransferClientType::Partners->csv())->toBe('PARCEIRO')
        ->and(LaraTransferClientType::International->csv())->toBe('INTERNACIONAL')
        ->and(ContactSource::LaraTransfer->label())->toBe('LaraTransfer');
});

it('records the email of a LaraTransfer contact with that source', function () {
    $contact = Contact::factory()->laraTransferClient()->create(['email' => 'cli@exemplo.test']);

    expect($contact->emails()->firstOrFail()->source)->toBe(ContactEmailSource::LaraTransfer);
});
