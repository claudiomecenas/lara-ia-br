<?php

use App\Enums\ContactPhoneKind;
use App\Enums\LaraTransferPhoneIssue;
use App\Models\Contact;
use App\Models\ContactMerge;
use App\Models\ContactPhone;

it('guarda o número canônico e recusa o que não normaliza', function () {
    $row = ContactPhone::factory()->create(['phone' => '(11) 98888-0000']);

    expect($row->phone)->toBe('+5511988880000')
        ->and($row->kind)->toBe(ContactPhoneKind::Previous);
    expect(fn () => ContactPhone::factory()->create(['phone' => 'abc']))->toThrow(InvalidArgumentException::class);
});

it('acha o outro contato que registrou o número, fora simulação e lixeira', function () {
    $a = Contact::factory()->create();
    $row = ContactPhone::factory()->create(['contact_id' => $a->id, 'phone' => '+5511988880000']);

    expect(ContactPhone::ownerOf('+5511988880000')?->is($row))->toBeTrue()
        ->and(ContactPhone::ownerOf('+5511988880000')->relationLoaded('contact'))->toBeTrue()
        ->and(ContactPhone::ownerOf('+5511988880000', exceptContactId: $a->id))->toBeNull()
        ->and(ContactPhone::ownerOf('+5567991110000'))->toBeNull();

    $a->delete();
    expect(ContactPhone::ownerOf('+5511988880000'))->toBeNull();
    $a->restore();

    $a->forceFill(['is_simulation' => true])->save();
    expect(ContactPhone::ownerOf('+5511988880000'))->toBeNull();
});

it('lista os outros números do mais novo para o mais antigo', function () {
    $contact = Contact::factory()->create();
    $old = ContactPhone::factory()->create(['contact_id' => $contact->id, 'phone' => '+5511988880000', 'created_at' => now()->subDay()]);
    $new = ContactPhone::factory()->create(['contact_id' => $contact->id, 'phone' => '+5567991110000', 'kind' => ContactPhoneKind::Other]);

    expect($contact->phones->pluck('id')->all())->toBe([$new->id, $old->id])
        ->and(ContactPhoneKind::Other->label())->toBe('Outro número')
        ->and(ContactPhoneKind::Previous->label())->toBe('Número antigo');
});

it('marca a pendência com o LaraTransfer e rotula os motivos', function () {
    $contact = Contact::factory()->create();
    expect($contact->hasLaraTransferPhonePending())->toBeFalse();

    $contact->forceFill([
        'laratransfer_phone_pending_at' => now(),
        'laratransfer_phone_issue' => LaraTransferPhoneIssue::PhoneTaken,
        'inbound_cutoff_at' => now(),
    ])->save();
    $contact->refresh();

    expect($contact->hasLaraTransferPhonePending())->toBeTrue()
        ->and($contact->laratransfer_phone_issue)->toBe(LaraTransferPhoneIssue::PhoneTaken)
        ->and($contact->inbound_cutoff_at)->not->toBeNull()
        ->and(LaraTransferPhoneIssue::Unavailable->label())->toBe('LaraTransfer fora do ar')
        ->and(LaraTransferPhoneIssue::PhoneTaken->label())->toBe('O número já é de outro cliente no LaraTransfer')
        ->and(LaraTransferPhoneIssue::ClientMissing->label())->toBe('Cliente não encontrado no LaraTransfer')
        ->and(LaraTransferPhoneIssue::NoteNotSaved->label())->toBe('Telefone corrigido; a observação não coube no LaraTransfer');
});

it('não deixa gravar em massa as colunas novas do contato', function () {
    $contact = new Contact;

    foreach (['inbound_cutoff_at', 'laratransfer_phone_pending_at', 'laratransfer_phone_issue', 'laratransfer_phone_conflict_contact_id'] as $column) {
        expect($contact->isFillable($column))->toBeFalse();
    }
});

it('guarda o registro da união e some com o contato que ficou', function () {
    $contact = Contact::factory()->create();
    $merge = ContactMerge::query()->create([
        'contact_id' => $contact->id,
        'absorbed' => ['id' => 9, 'phone' => '+5567991110000'],
        'primary_phone' => '+5511988880000',
        'user_id' => null,
    ]);

    expect($merge->fresh()->absorbed)->toBe(['id' => 9, 'phone' => '+5567991110000']);

    $contact->forceDelete();
    expect(ContactMerge::query()->count())->toBe(0);
});
