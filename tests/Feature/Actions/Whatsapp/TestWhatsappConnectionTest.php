<?php

use App\Actions\Whatsapp\TestWhatsappConnection;
use App\Enums\WhatsappAccountFailure;
use App\Models\WhatsappNumber;
use App\Models\WhatsappNumberOwner;
use App\Services\Whatsapp\MetaPhoneNumber;
use App\Services\Whatsapp\WhatsappAccountApi;
use App\Support\TenantSettings;
use App\Support\WhatsappConnectionReport;
use Tests\Support\FakeWhatsappAccountApi;

/**
 * Puts the fake in place of the account reads and returns it, to count the reads.
 */
function useFakeAccountApi(FakeWhatsappAccountApi $fake): FakeWhatsappAccountApi
{
    app()->instance(WhatsappAccountApi::class, $fake);

    return $fake;
}

function storeWhatsappCredentials(): void
{
    useWhatsappToken('tok-teste-123');
    TenantSettings::setWhatsappBusinessAccountId('200000000000001');
}

it('reports a working token, the account found and its numbers, writing nothing', function () {
    storeWhatsappCredentials();
    $fake = useFakeAccountApi(FakeWhatsappAccountApi::returning([
        new MetaPhoneNumber('100000000000001', '+55 11 99999-0001'),
        new MetaPhoneNumber('100000000000002', '+55 11 3333-0002'),
    ]));
    $numbersBefore = WhatsappNumber::query()->count();
    $ownersBefore = WhatsappNumberOwner::query()->count();

    $report = app(TestWhatsappConnection::class)->handle();

    expect($report)->toBeInstanceOf(WhatsappConnectionReport::class)
        ->and($report->successful)->toBeTrue()
        ->and($report->failure)->toBeNull()
        ->and($report->missing)->toBe([])
        ->and($report->message)->toContain('token')
        ->and($report->message)->toContain('conta')
        ->and($report->numbers)->toBe([
            ['phone' => '+55 (11) 99999-0001', 'id' => '100000000000001'],
            ['phone' => '+55 (11) 3333-0002', 'id' => '100000000000002'],
        ])
        ->and($fake->reads)->toBe(1)
        ->and(WhatsappNumber::query()->count())->toBe($numbersBefore)
        ->and(WhatsappNumberOwner::query()->count())->toBe($ownersBefore);
});

it('says when the account has no number yet', function () {
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::returning([]));

    $report = app(TestWhatsappConnection::class)->handle();

    expect($report->successful)->toBeTrue()
        ->and($report->numbers)->toBe([])
        ->and($report->message)->toContain('nenhum número');
});

it('gives one message in Portuguese for each reason, with the text of Meta and without the token', function (WhatsappAccountFailure $reason) {
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::failing($reason, 'Detalhe da Meta 123'));

    $report = app(TestWhatsappConnection::class)->handle();

    expect($report->successful)->toBeFalse()
        ->and($report->failure)->toBe($reason)
        ->and($report->numbers)->toBe([])
        ->and($report->message)->toStartWith($reason->message())
        ->and($report->message)->toContain('Detalhe da Meta 123')
        ->and($report->message)->not->toContain('tok-teste-123');
})->with([
    'token recusado' => [WhatsappAccountFailure::InvalidToken],
    'conta não encontrada' => [WhatsappAccountFailure::AccountNotFound],
    'acesso negado' => [WhatsappAccountFailure::AccessDenied],
    'Meta inacessível' => [WhatsappAccountFailure::Unreachable],
]);

it('has four different messages for the four reasons', function () {
    $messages = array_map(
        fn (WhatsappAccountFailure $reason): string => $reason->message(),
        [WhatsappAccountFailure::InvalidToken, WhatsappAccountFailure::AccountNotFound, WhatsappAccountFailure::AccessDenied, WhatsappAccountFailure::Unreachable],
    );

    expect(array_unique($messages))->toHaveCount(4);
});

it('leaves out the text of Meta when there is none', function () {
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::failing(WhatsappAccountFailure::Unreachable));

    $report = app(TestWhatsappConnection::class)->handle();

    expect($report->message)->toBe(WhatsappAccountFailure::Unreachable->message());
});

it('does not call Meta and names the missing field', function (Closure $arrange, string $field) {
    $arrange();
    $fake = useFakeAccountApi(FakeWhatsappAccountApi::returning([new MetaPhoneNumber('100000000000001', '+55 11 99999-0001')]));

    $report = app(TestWhatsappConnection::class)->handle();

    expect($report->successful)->toBeFalse()
        ->and($report->failure)->toBeNull()
        ->and($report->missing)->toBe([$field])
        ->and($report->message)->toContain($field)
        ->and($report->numbers)->toBe([])
        ->and($fake->reads)->toBe(0);
})->with([
    'sem token' => [fn () => TenantSettings::setWhatsappBusinessAccountId('200000000000001'), WhatsappAccountApi::FIELD_TOKEN],
    'sem conta' => [fn () => useWhatsappToken('tok-teste-123'), WhatsappAccountApi::FIELD_ACCOUNT],
]);

it('names both fields when nothing is stored', function () {
    $fake = useFakeAccountApi(FakeWhatsappAccountApi::returning());

    $report = app(TestWhatsappConnection::class)->handle();

    expect($report->missing)->toBe([WhatsappAccountApi::FIELD_ACCOUNT, WhatsappAccountApi::FIELD_TOKEN])
        ->and($report->message)->toContain(WhatsappAccountApi::FIELD_ACCOUNT)
        ->and($report->message)->toContain(WhatsappAccountApi::FIELD_TOKEN)
        ->and($fake->reads)->toBe(0);
});

it('turns an unexpected failure of the service into a report instead of an exception', function () {
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::breaking());

    $report = app(TestWhatsappConnection::class)->handle();

    expect($report->successful)->toBeFalse()
        ->and($report->failure)->toBe(WhatsappAccountFailure::Other)
        ->and($report->message)->toBe(WhatsappAccountFailure::Other->message())
        ->and($report->message)->not->toContain('Falha inesperada do cliente');
});
