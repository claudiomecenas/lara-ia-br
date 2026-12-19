<?php

use App\Enums\LaraTransferClientType;
use App\Services\LaraTransfer\ClientLookup;
use App\Services\LaraTransfer\ClientPhoneUpdate;
use App\Services\LaraTransfer\ClientPhoneUpdateStatus;
use App\Services\LaraTransfer\HttpLaraTransferClient;
use App\Services\LaraTransfer\LaraTransferClient;
use App\Services\LaraTransfer\LaraTransferUnavailable;
use App\Services\LaraTransfer\UnconfiguredLaraTransferClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeLaraTransferClient;

beforeEach(function () {
    $this->client = new HttpLaraTransferClient('https://erp.test/api', 'erp-token', 3, 10);
});

function laraTransferPayload(): array
{
    return [
        'client' => ['id' => 7, 'name' => 'Mariana Exemplo', 'created_at' => '2024-03-05T10:20:30.000000Z', 'transfers_count' => 12],
        'transfers' => [[
            'id' => 99,
            'departure_date' => '2026-09-01',
            'departure_time' => '14:30',
            'origin_address' => 'Aeroporto Fictício',
            'destination_address' => 'Hotel Fictício',
            'pax' => 3,
            'bags' => 2,
            'stops' => 1,
            'round_trip' => true,
            'in_out' => 'in',
            'origin_back' => 'Hotel Fictício',
            'destination_back' => 'Aeroporto Fictício',
            'car_type' => 'Van',
            'transfer_type' => 'Privativo',
            'situation' => 'Concluído',
            'negotiated_value' => 450.5,
            'payment_type' => 'pix',
            'obs' => 'observação interna',
        ]],
    ];
}

it('binds the unconfigured client without a url and the http client with one', function () {
    config(['services.laratransfer.url' => '']);
    $unconfigured = app(LaraTransferClient::class);
    expect($unconfigured)->toBeInstanceOf(UnconfiguredLaraTransferClient::class)
        ->and($unconfigured->isConfigured())->toBeFalse()
        ->and(fn () => $unconfigured->findByPhone('+5511999990000'))->toThrow(LaraTransferUnavailable::class, 'LaraTransfer não configurado');

    config(['services.laratransfer.url' => 'https://erp.test/api']);
    $http = app(LaraTransferClient::class);
    expect($http)->toBeInstanceOf(HttpLaraTransferClient::class)
        ->and($http->isConfigured())->toBeTrue();
});

it('looks up the phone with bearer and maps only the allowed fields', function () {
    Http::fake(['erp.test/api/clients/transfers*' => Http::response(laraTransferPayload())]);

    $lookup = $this->client->findByPhone('+5511999990000');

    Http::assertSent(fn (Request $r) => $r->method() === 'GET'
        && str_starts_with($r->url(), 'https://erp.test/api/clients/transfers?')
        && str_contains($r->url(), 'phone=%2B5511999990000')
        && str_contains($r->url(), 'limit=10')
        && $r->hasHeader('Authorization', 'Bearer erp-token')
        && $r->hasHeader('Accept', 'application/json'));

    expect($lookup)->toBeInstanceOf(ClientLookup::class)
        ->and($lookup->name)->toBe('Mariana Exemplo')
        ->and($lookup->since)->toBe('2024-03-05')
        ->and($lookup->transfersCount)->toBe(12)
        ->and($lookup->transfers)->toBe([[
            'date' => '2026-09-01',
            'time' => '14:30',
            'origin' => 'Aeroporto Fictício',
            'destination' => 'Hotel Fictício',
            'pax' => 3,
            'bags' => 2,
            'stops' => 1,
            'round_trip' => true,
            'origin_back' => 'Hotel Fictício',
            'destination_back' => 'Aeroporto Fictício',
            'car_type' => 'Van',
            'transfer_type' => 'Privativo',
            'situation' => 'Concluído',
        ]]);

    $json = json_encode($lookup->toArray());
    expect($json)->not->toContain('negotiated_value')->not->toContain('payment_type')->not->toContain('obs')->not->toContain('450');
    expect($lookup->toArray())->toHaveKeys(['name', 'since', 'transfers_count', 'transfers']);
});

it('returns null when the phone is not a client', function () {
    Http::fake(['erp.test/*' => Http::response(['client' => null, 'transfers' => []])]);

    expect($this->client->findByPhone('+5511999990000'))->toBeNull();
});

it('keeps since null when the client has no created_at', function () {
    $payload = laraTransferPayload();
    unset($payload['client']['created_at']);
    Http::fake(['erp.test/*' => Http::response($payload)]);

    expect($this->client->findByPhone('+5511999990000')->since)->toBeNull();
});

it('throws unavailable on 500 and 401', function (int $status) {
    Http::fake(['erp.test/*' => Http::response('erro', $status)]);

    expect(fn () => $this->client->findByPhone('+5511999990000'))->toThrow(LaraTransferUnavailable::class);
})->with([500, 401]);

it('throws unavailable on connection failure keeping the original exception', function () {
    Http::fake(fn () => throw new ConnectionException('timeout'));

    try {
        $this->client->findByPhone('+5511999990000');
        $this->fail('Deveria lançar');
    } catch (LaraTransferUnavailable $e) {
        expect($e->getPrevious())->toBeInstanceOf(ConnectionException::class);
    }
});

it('searches clients by query with bearer and keeps only the normalizable phones', function () {
    Http::fake(['erp.test/api/clients?*' => Http::response(['data' => [
        ['id' => 1, 'name' => 'Mariana Exemplo', 'phone_number' => '(11) 98802-9000', 'email' => 'mariana@exemplo.test', 'client_type' => 'pf', 'status' => 'active', 'updated_at' => '2026-10-01T10:00:00Z'],
        ['id' => 2, 'name' => 'Mário Fictício', 'phone_number' => '+55 21 3333-4444', 'email' => null, 'client_type' => 'pf', 'status' => 'active', 'updated_at' => null],
        ['id' => 3, 'name' => 'Marta Sem Telefone', 'phone_number' => '123', 'email' => null, 'client_type' => 'pf', 'status' => 'active', 'updated_at' => null],
        ['id' => 4, 'name' => 'Marcos Nulo', 'phone_number' => null, 'email' => null, 'client_type' => 'pj', 'status' => 'active', 'updated_at' => null],
    ]])]);

    $results = $this->client->searchClients('mar');

    Http::assertSent(fn (Request $r) => $r->method() === 'GET'
        && str_starts_with($r->url(), 'https://erp.test/api/clients?')
        && str_contains($r->url(), 'q=mar')
        && $r->hasHeader('Authorization', 'Bearer erp-token')
        && $r->hasHeader('Accept', 'application/json'));

    expect($results)->toBe([
        ['name' => 'Mariana Exemplo', 'phone' => '+5511988029000'],
        ['name' => 'Mário Fictício', 'phone' => '+552133334444'],
    ]);
});

it('throws unavailable when the search fails', function () {
    Http::fake(['erp.test/*' => Http::response('erro', 500)]);

    expect(fn () => $this->client->searchClients('mar'))->toThrow(LaraTransferUnavailable::class);
});

it('throws unavailable on connection failure while searching', function () {
    Http::fake(fn () => throw new ConnectionException('timeout'));

    expect(fn () => $this->client->searchClients('mar'))->toThrow(LaraTransferUnavailable::class);
});

it('returns no clients when unconfigured', function () {
    expect((new UnconfiguredLaraTransferClient)->searchClients('mar'))->toBe([]);
});

function clientsPagePayload(array $rows): array
{
    return ['data' => $rows, 'current_page' => 1, 'last_page' => 3, 'total' => 1200];
}

it('reads one clients page, normalizing phones and tolerating unknown types', function () {
    Http::fake(['erp.test/api/lara-atende/clients*' => Http::response(clientsPagePayload([
        ['id' => 1, 'name' => 'Ana Exemplo', 'phone_number' => '(11) 98802-9000', 'email' => 'ana@exemplo.test', 'city' => 'Santos', 'state' => 'SP', 'client_type' => 'PF', 'transfers_count' => 2],
        ['id' => 2, 'name' => 'John Example', 'phone_number' => '+1 415 555 0132', 'email' => null, 'city' => null, 'state' => null, 'client_type' => 'XYZ', 'transfers_count' => 0],
        ['id' => 3, 'name' => 'Sem Telefone', 'phone_number' => 'abc', 'email' => null, 'city' => null, 'state' => null, 'client_type' => 'PARTNERS', 'transfers_count' => 1],
    ]))]);

    $page = $this->client->clientsPage(2);

    expect($page->lastPage)->toBe(3)->and($page->total)->toBe(1200)->and($page->rows)->toHaveCount(3)
        ->and($page->rows[0]->phone)->toBe('+5511988029000')
        ->and($page->rows[0]->rawPhone)->toBe('(11) 98802-9000')
        ->and($page->rows[0]->type)->toBe(LaraTransferClientType::PF)
        ->and($page->rows[0]->transfers)->toBe(2)
        ->and($page->rows[1]->phone)->toBe('+14155550132')
        ->and($page->rows[1]->type)->toBeNull()
        ->and($page->rows[2]->phone)->toBeNull()
        ->and($page->rows[2]->type)->toBe(LaraTransferClientType::Partners);

    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/lara-atende/clients') && $r['page'] == 2 && $r->hasHeader('Authorization'));
});

it('fails the clients page with LaraTransferUnavailable on HTTP errors and when unconfigured', function () {
    Http::fake(['erp.test/api/*' => Http::response([], 500)]);

    expect(fn () => $this->client->clientsPage(1))->toThrow(LaraTransferUnavailable::class);
    expect(fn () => (new UnconfiguredLaraTransferClient)->clientsPage(1))->toThrow(LaraTransferUnavailable::class, 'LaraTransfer não configurado.');
});

it('refuses a 200 clients page without a usable body', function (array $body) {
    Http::fake(['erp.test/api/lara-atende/clients*' => Http::response($body)]);

    expect(fn () => $this->client->clientsPage(2))
        ->toThrow(LaraTransferUnavailable::class, 'LaraTransfer devolveu uma página inválida (página 2).');
})->with([
    'unknown body' => [['foo' => 1]],
    'data without last_page' => [['data' => [], 'total' => 3]],
    'data without total' => [['data' => [], 'last_page' => 1]],
    'data not an array' => [['data' => 'x', 'last_page' => 1, 'total' => 0]],
]);

it('fixes the phone of a client with PATCH and reports whether the note was saved', function (bool $noteSaved) {
    Http::fake(['erp.test/*' => Http::response(['data' => ['id' => 7, 'name' => 'Mariana Exemplo', 'phone_number' => '+5511988880000', 'note_saved' => $noteSaved]], 200)]);

    $result = $this->client->updateClientPhone(7, '+5511988880000', ['Telefone trocado', 'Segunda nota']);

    expect($result->status)->toBe(ClientPhoneUpdateStatus::Updated)
        ->and($result->noteSaved)->toBe($noteSaved)
        ->and($result->conflictName)->toBeNull();

    Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
        && $request->url() === 'https://erp.test/api/lara-atende/clients/7/phone'
        && $request->hasHeader('Authorization', 'Bearer erp-token')
        && $request['phone_number'] === '+5511988880000'
        && $request['notes'] === ['Telefone trocado', 'Segunda nota']);
})->with([true, false]);

it('reports the phone already taken by another client', function () {
    Http::fake(['erp.test/*' => Http::response(['message' => 'Telefone em uso.', 'conflict' => ['id' => 9, 'name' => 'Outro Exemplo']], 409)]);

    $result = $this->client->updateClientPhone(7, '+5511988880000', []);

    expect($result->status)->toBe(ClientPhoneUpdateStatus::PhoneTaken)
        ->and($result->conflictName)->toBe('Outro Exemplo');
});

it('reports a client that no longer exists', function () {
    Http::fake(['erp.test/*' => Http::response(['message' => 'Cliente não encontrado.', 'error' => 'client_missing'], 404)]);

    expect($this->client->updateClientPhone(7, '+5511988880000', [])->status)->toBe(ClientPhoneUpdateStatus::ClientMissing);
});

it('treats a 404 without the client_missing marker as LaraTransfer being unavailable', function (mixed $body) {
    Http::fake(['erp.test/*' => Http::response($body, 404)]);

    expect(fn () => $this->client->updateClientPhone(7, '+5511988880000', []))->toThrow(LaraTransferUnavailable::class);
})->with([
    'missing route' => [['message' => 'The route api/lara-atende/clients/7/phone could not be found.']],
    'html' => ['<html>Not Found</html>'],
    'other error' => [['error' => 'something_else']],
]);

it('fails the phone fix with LaraTransferUnavailable on HTTP errors, invalid answers and timeouts', function (int $status, array $body) {
    Http::fake(['erp.test/*' => Http::response($body, $status)]);

    expect(fn () => $this->client->updateClientPhone(7, '+5511988880000', []))->toThrow(LaraTransferUnavailable::class);
})->with([
    '500' => [500, []],
    '401' => [401, []],
    '422' => [422, ['message' => 'Telefone inválido.']],
    '200 without note_saved' => [200, ['data' => ['id' => 7]]],
    '200 with non boolean note_saved' => [200, ['data' => ['note_saved' => 'yes']]],
]);

it('fails the phone fix on connection failure keeping the original exception', function () {
    Http::fake(fn () => throw new ConnectionException('timeout'));

    try {
        $this->client->updateClientPhone(7, '+5511988880000', []);
        $this->fail('should throw');
    } catch (LaraTransferUnavailable $e) {
        expect($e->getPrevious())->toBeInstanceOf(ConnectionException::class);
    }
});

it('fails the phone fix when unconfigured', function () {
    expect(fn () => (new UnconfiguredLaraTransferClient)->updateClientPhone(7, '+5511988880000', []))
        ->toThrow(LaraTransferUnavailable::class, 'LaraTransfer não configurado.');
});

it('records phone fixes in the fake and can fail or answer with a canned result', function () {
    $fake = new FakeLaraTransferClient;

    expect($fake->updateClientPhone(7, '+5511988880000', ['a'])->status)->toBe(ClientPhoneUpdateStatus::Updated)
        ->and($fake->phoneUpdates())->toBe([['clientId' => 7, 'phone' => '+5511988880000', 'notes' => ['a']]]);

    $fake->nextPhoneUpdate(new ClientPhoneUpdate(ClientPhoneUpdateStatus::PhoneTaken, conflictName: 'X'));
    expect($fake->updateClientPhone(8, '+5567991110000', [])->conflictName)->toBe('X');

    expect(fn () => $fake->failing()->updateClientPhone(7, '+5511988880000', []))->toThrow(LaraTransferUnavailable::class);
});
