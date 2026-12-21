<?php

use App\Enums\WhatsappAccountFailure;
use App\Services\Whatsapp\GraphWhatsappAccountApi;
use App\Services\Whatsapp\MetaPhoneNumber;
use App\Services\Whatsapp\MetaTemplate;
use App\Services\Whatsapp\TenantWhatsappAccountApi;
use App\Services\Whatsapp\UnconfiguredWhatsappAccountApi;
use App\Services\Whatsapp\WhatsappAccountApi;
use App\Services\Whatsapp\WhatsappAccountUnavailable;
use App\Support\TenantSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * A page of numbers as Meta answers it, with the address of the next one when given.
 *
 * @param  list<string>  $ids
 * @return array<string, mixed>
 */
function metaNumbersPage(array $ids, ?string $next = null): array
{
    $page = ['data' => array_map(fn (string $id): array => [
        'id' => $id,
        'display_phone_number' => '+55 11 99999-'.substr($id, -4),
    ], $ids)];

    if ($next !== null) {
        $page['paging'] = ['next' => $next];
    }

    return $page;
}

/**
 * The account API of the started company, with the invented token and account stored.
 */
function configuredAccountApi(): WhatsappAccountApi
{
    useWhatsappToken('tok-teste-123');
    TenantSettings::setWhatsappBusinessAccountId('200000000000001');

    return app(WhatsappAccountApi::class);
}

/**
 * The failure the call raised, or a test failure when it raised none.
 */
function accountFailureOf(Closure $call): WhatsappAccountUnavailable
{
    try {
        $call();
    } catch (WhatsappAccountUnavailable $e) {
        return $e;
    }

    throw new RuntimeException('Nenhuma falha foi lançada.');
}

beforeEach(function () {
    config(['services.whatsapp.graph_version' => 'v23.0']);
    Http::preventStrayRequests();
});

it('is the tenant client the container gives for the interface', function () {
    expect(app(WhatsappAccountApi::class))->toBeInstanceOf(TenantWhatsappAccountApi::class);
});

it('reads the numbers with the bearer token, the configured version and only GET', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(metaNumbersPage(['100000000000001', '100000000000002']))]);

    $numbers = configuredAccountApi()->phoneNumbers();

    expect($numbers)->toHaveCount(2)
        ->and($numbers[0])->toBeInstanceOf(MetaPhoneNumber::class)
        ->and($numbers[0]->id)->toBe('100000000000001')
        ->and($numbers[0]->displayPhoneNumber)->toBe('+55 11 99999-0001');

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && $request->hasHeader('Authorization', 'Bearer tok-teste-123')
        && str_starts_with($request->url(), 'https://graph.facebook.com/v23.0/200000000000001/phone_numbers?')
        && $request['fields'] === 'id,display_phone_number'
        && (int) $request['limit'] === 100);
});

it('reads the templates with the bearer token, the configured version and only GET', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['data' => [[
        'name' => 'retomada_atendimento',
        'language' => 'pt_BR',
        'category' => 'UTILITY',
        'status' => 'APPROVED',
        'components' => [
            ['type' => 'BODY', 'text' => 'Olá, {{1}}! Podemos continuar?'],
            ['type' => 'BUTTONS', 'buttons' => [['type' => 'QUICK_REPLY', 'text' => 'Sim']]],
        ],
    ]]])]);

    $templates = configuredAccountApi()->messageTemplates();

    expect($templates)->toHaveCount(1)
        ->and($templates[0])->toBeInstanceOf(MetaTemplate::class)
        ->and($templates[0]->name)->toBe('retomada_atendimento')
        ->and($templates[0]->language)->toBe('pt_BR')
        ->and($templates[0]->category)->toBe('UTILITY')
        ->and($templates[0]->status)->toBe('APPROVED')
        ->and($templates[0]->body())->toBe('Olá, {{1}}! Podemos continuar?')
        ->and($templates[0]->components)->toHaveCount(2);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && $request->hasHeader('Authorization', 'Bearer tok-teste-123')
        && str_starts_with($request->url(), 'https://graph.facebook.com/v23.0/200000000000001/message_templates?')
        && $request['fields'] === 'name,language,category,status,components'
        && (int) $request['limit'] === 100);
});

it('joins the pages Meta points to', function () {
    $next = 'https://graph.facebook.com/v23.0/200000000000001/phone_numbers?after=cursor2';

    Http::fake([
        'graph.facebook.com/*after=cursor2*' => Http::response(metaNumbersPage(['100000000000003'])),
        'graph.facebook.com/*' => Http::response(metaNumbersPage(['100000000000001', '100000000000002'], $next)),
    ]);

    $ids = array_map(fn (MetaPhoneNumber $number): string => $number->id, configuredAccountApi()->phoneNumbers());

    expect($ids)->toBe(['100000000000001', '100000000000002', '100000000000003']);
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->url() === $next
        && $request->method() === 'GET'
        && $request->hasHeader('Authorization', 'Bearer tok-teste-123'));
});

it('does not follow a next page on another host', function () {
    Http::fake([
        'graph.facebook.com/*' => Http::response(metaNumbersPage(['100000000000001'], 'https://outro-host.test/pagina-2')),
        '*' => Http::response(metaNumbersPage(['100000000000099'])),
    ]);

    $numbers = configuredAccountApi()->phoneNumbers();

    expect($numbers)->toHaveCount(1);
    Http::assertSentCount(1);
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'outro-host.test'));
});

it('stops at the tenth page and never asks for the eleventh', function () {
    $sequence = Http::sequence();

    foreach (range(1, 11) as $page) {
        $sequence->push(metaNumbersPage(
            [sprintf('1000000000000%02d', $page)],
            'https://graph.facebook.com/v23.0/200000000000001/phone_numbers?after=cursor'.($page + 1),
        ));
    }

    Http::fake(['graph.facebook.com/*' => $sequence]);

    $numbers = configuredAccountApi()->phoneNumbers();

    expect($numbers)->toHaveCount(10);
    Http::assertSentCount(10);
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'after=cursor11'));
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET');
    expect(Http::recorded()->every(fn (array $pair): bool => $pair[0]->method() === 'GET'))->toBeTrue();
});

it('turns each error of Meta into its reason', function (Closure $answer, WhatsappAccountFailure $reason) {
    Http::fake(['graph.facebook.com/*' => $answer]);

    $failure = accountFailureOf(fn () => configuredAccountApi()->phoneNumbers());

    expect($failure->reason)->toBe($reason);
})->with([
    'HTTP 401' => [fn () => Http::response(['error' => ['message' => 'Unauthorized']], 401), WhatsappAccountFailure::InvalidToken],
    'código 190' => [fn () => Http::response(['error' => ['message' => 'Invalid OAuth access token.', 'code' => 190]], 400), WhatsappAccountFailure::InvalidToken],
    'HTTP 404' => [fn () => Http::response(['error' => ['message' => 'Not found']], 404), WhatsappAccountFailure::AccountNotFound],
    'código 100' => [fn () => Http::response(['error' => ['message' => 'Unsupported get request.', 'code' => 100]], 400), WhatsappAccountFailure::AccountNotFound],
    'HTTP 403' => [fn () => Http::response(['error' => ['message' => 'Forbidden']], 403), WhatsappAccountFailure::AccessDenied],
    'código 10' => [fn () => Http::response(['error' => ['message' => 'Permission denied', 'code' => 10]], 400), WhatsappAccountFailure::AccessDenied],
    'código 200' => [fn () => Http::response(['error' => ['message' => 'Permissions error', 'code' => 200]], 400), WhatsappAccountFailure::AccessDenied],
    'falha de conexão' => [fn () => throw new ConnectionException('cURL error 6: Could not resolve host'), WhatsappAccountFailure::Unreachable],
    'HTTP 500' => [fn () => Http::response(['error' => ['message' => 'Service unavailable']], 500), WhatsappAccountFailure::Unreachable],
    'HTTP 503' => [fn () => Http::response('', 503), WhatsappAccountFailure::Unreachable],
    'outro erro' => [fn () => Http::response(['error' => ['message' => 'Rate limit', 'code' => 4]], 400), WhatsappAccountFailure::Other],
    'resposta sem lista' => [fn () => Http::response(['algo' => 'estranho']), WhatsappAccountFailure::Other],
]);

it('keeps the text of Meta and never the token in the failure', function (Closure $answer) {
    Http::fake(['graph.facebook.com/*' => $answer]);

    $failure = accountFailureOf(fn () => configuredAccountApi()->messageTemplates());

    expect($failure->getMessage())->not->toContain('tok-teste-123')
        ->and((string) $failure->metaMessage)->not->toContain('tok-teste-123')
        ->and($failure->getPrevious())->toBeNull();
})->with([
    'texto da Meta' => [fn () => Http::response(['error' => ['message' => 'Token tok-teste-123 inválido', 'code' => 190]], 401)],
    'falha de conexão' => [fn () => throw new ConnectionException('cURL error 28 em https://graph.facebook.com/x?access_token=tok-teste-123')],
]);

it('carries the text Meta gave, with the token replaced', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Token tok-teste-123 expirou', 'code' => 190]], 401)]);

    $failure = accountFailureOf(fn () => configuredAccountApi()->phoneNumbers());

    expect($failure->metaMessage)->toBe('Token *** expirou')
        ->and($failure->getMessage())->toContain('Token *** expirou');
});

it('says what is missing and sends nothing without token or account', function (Closure $arrange, array $missing) {
    Http::fake();
    $arrange();

    $api = app(WhatsappAccountApi::class);

    expect($api->missing())->toBe($missing)
        ->and(fn () => $api->phoneNumbers())->toThrow(WhatsappAccountUnavailable::class)
        ->and(fn () => $api->messageTemplates())->toThrow(WhatsappAccountUnavailable::class);

    Http::assertNothingSent();
})->with([
    'nada salvo' => [fn () => null, [WhatsappAccountApi::FIELD_ACCOUNT, WhatsappAccountApi::FIELD_TOKEN]],
    'sem token' => [fn () => TenantSettings::setWhatsappBusinessAccountId('200000000000001'), [WhatsappAccountApi::FIELD_TOKEN]],
    'sem conta' => [fn () => useWhatsappToken('tok-teste-123'), [WhatsappAccountApi::FIELD_ACCOUNT]],
]);

it('reads the credentials of the company on every call', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(metaNumbersPage([]))]);

    $api = app(WhatsappAccountApi::class);
    expect($api->missing())->not->toBe([]);

    useWhatsappToken('tok-teste-123');
    TenantSettings::setWhatsappBusinessAccountId('200000000000001');

    expect($api->missing())->toBe([])
        ->and($api->phoneNumbers())->toBe([]);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer tok-teste-123'));
});

it('builds the real and the unconfigured clients directly', function () {
    expect((new GraphWhatsappAccountApi('tok-teste-123', '200000000000001', 'v23.0'))->missing())->toBe([])
        ->and((new UnconfiguredWhatsappAccountApi([WhatsappAccountApi::FIELD_TOKEN]))->missing())->toBe([WhatsappAccountApi::FIELD_TOKEN]);
});
