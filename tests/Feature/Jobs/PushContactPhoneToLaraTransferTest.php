<?php

use App\Enums\ContactPhoneKind;
use App\Enums\LaraTransferPhoneIssue;
use App\Jobs\PushContactPhoneToLaraTransfer;
use App\Models\Contact;
use App\Models\ContactPhone;
use App\Services\LaraTransfer\ClientPhoneUpdate;
use App\Services\LaraTransfer\ClientPhoneUpdateStatus;
use App\Services\LaraTransfer\LaraTransferClient;
use App\Services\LaraTransfer\LaraTransferUnavailable;
use Tests\Support\FakeLaraTransferClient;

beforeEach(function () {
    $this->fake = new FakeLaraTransferClient;
    app()->instance(LaraTransferClient::class, $this->fake);
});

function runPush(int $contactId): void
{
    (new PushContactPhoneToLaraTransfer($contactId))->handle(app(LaraTransferClient::class));
}

it('manda o principal e uma linha por outro número, e limpa a pendência', function () {
    $contact = clientContact(['phone' => '+5567991110000', 'laratransfer_client_id' => 7, 'laratransfer_phone_pending_at' => now()]);
    ContactPhone::factory()->for($contact)->create(['phone' => '+5511988880000', 'kind' => ContactPhoneKind::Previous, 'created_at' => '2026-12-08 15:00:00']);

    runPush($contact->id);

    expect($this->fake->phoneUpdates())->toBe([['clientId' => 7, 'phone' => '+5567991110000',
        'notes' => ['Número antigo: +55 (11) 98888-0000 (Lara Atende, 08/12/2026)']]]);
    expect($contact->fresh()->laratransfer_phone_pending_at)->toBeNull();
    expect($contact->fresh()->laratransfer_phone_issue)->toBeNull();
});

it('grava cada motivo', function (ClientPhoneUpdate $result, LaraTransferPhoneIssue $issue) {
    $contact = clientContact(['laratransfer_phone_pending_at' => now()]);
    ContactPhone::factory()->for($contact)->create(['phone' => '+5511988880000']);
    $this->fake->nextPhoneUpdate($result);

    runPush($contact->id);

    expect($contact->fresh()->laratransfer_phone_issue)->toBe($issue);
    expect($contact->fresh()->laratransfer_phone_pending_at)->not->toBeNull();
})->with([
    'número de outro cliente' => [new ClientPhoneUpdate(ClientPhoneUpdateStatus::PhoneTaken), LaraTransferPhoneIssue::PhoneTaken],
    'cliente sumiu' => [new ClientPhoneUpdate(ClientPhoneUpdateStatus::ClientMissing), LaraTransferPhoneIssue::ClientMissing],
    'observação não coube' => [new ClientPhoneUpdate(ClientPhoneUpdateStatus::Updated, noteSaved: false), LaraTransferPhoneIssue::NoteNotSaved],
]);

it('relança quando o LaraTransfer está fora e marca indisponível ao esgotar', function () {
    $contact = clientContact(['laratransfer_phone_pending_at' => now()]);
    $this->fake->failing();

    expect(fn () => runPush($contact->id))->toThrow(LaraTransferUnavailable::class);
    expect($contact->fresh()->laratransfer_phone_issue)->toBeNull();

    (new PushContactPhoneToLaraTransfer($contact->id))->failed(new LaraTransferUnavailable('fora'));

    expect($contact->fresh()->laratransfer_phone_issue)->toBe(LaraTransferPhoneIssue::Unavailable);
    expect($contact->fresh()->laratransfer_phone_pending_at)->not->toBeNull();
});

it('ao esgotar as tentativas deixa a pendência aberta mesmo quando um envio anterior a limpou', function () {
    $contact = clientContact(['laratransfer_phone_pending_at' => null, 'laratransfer_phone_issue' => null]);

    (new PushContactPhoneToLaraTransfer($contact->id))->failed(new LaraTransferUnavailable('fora'));

    $contact->refresh();
    expect($contact->laratransfer_phone_issue)->toBe(LaraTransferPhoneIssue::Unavailable)
        ->and($contact->laratransfer_phone_pending_at)->not->toBeNull();
});

it('ao esgotar as tentativas mantém a data da pendência que já existia', function () {
    $since = now()->subHour()->startOfSecond();
    $contact = clientContact(['laratransfer_phone_pending_at' => $since]);

    (new PushContactPhoneToLaraTransfer($contact->id))->failed(new LaraTransferUnavailable('fora'));

    expect($contact->fresh()->laratransfer_phone_pending_at->equalTo($since))->toBeTrue();
});

it('não chama nada para contato sem marca de cliente, inexistente ou na lixeira', function () {
    $plain = Contact::factory()->create();
    $trashed = clientContact();
    $trashed->delete();

    runPush($plain->id);
    runPush($trashed->id);
    runPush(999999);
    (new PushContactPhoneToLaraTransfer(999999))->failed(null);

    expect($this->fake->phoneUpdates())->toBe([]);
    expect($this->fake->calls())->toBe(0);
});

it('rodar duas vezes manda o mesmo pedido e deixa o mesmo estado', function () {
    $contact = clientContact(['laratransfer_phone_pending_at' => now()]);
    ContactPhone::factory()->for($contact)->create(['phone' => '+5511988880000']);

    runPush($contact->id);
    $first = $contact->fresh()->only(['laratransfer_phone_pending_at', 'laratransfer_phone_issue']);
    runPush($contact->id);

    [$a, $b] = $this->fake->phoneUpdates();
    expect($a)->toBe($b);
    expect($contact->fresh()->only(['laratransfer_phone_pending_at', 'laratransfer_phone_issue']))->toBe($first);
});

it('manda no máximo cinco linhas, as mais recentes', function () {
    $contact = clientContact();
    foreach (range(1, 6) as $day) {
        ContactPhone::factory()->for($contact)->create([
            'phone' => '+551198888000'.$day,
            'created_at' => "2026-12-0{$day} 10:00:00",
        ]);
    }

    runPush($contact->id);

    $notes = $this->fake->phoneUpdates()[0]['notes'];
    expect($notes)->toHaveCount(5)
        ->and($notes[0])->toContain('(11) 98888-0006')
        ->and($notes[4])->toContain('(11) 98888-0002');
});

it('usa o número cru quando ele não tem formato brasileiro', function () {
    $contact = clientContact();
    ContactPhone::factory()->for($contact)->create(['phone' => '+351912345678', 'kind' => ContactPhoneKind::Other, 'created_at' => '2026-12-08 15:00:00']);

    runPush($contact->id);

    expect($this->fake->phoneUpdates()[0]['notes'])->toBe(['Outro número: +351912345678 (Lara Atende, 08/12/2026)']);
});
