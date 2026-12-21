<?php

use App\Actions\Whatsapp\HandleMetaWebhook;
use App\Enums\DeliveryStatus;
use App\Filament\Pages\WhatsappSettings;
use App\Http\Middleware\VerifyMetaSignature;
use App\Jobs\DeliverWhatsappMessage;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Setting;
use App\Models\WhatsappNumber;
use App\Services\Whatsapp\WhatsappAccountApi;
use App\Services\Whatsapp\WhatsappCloudApi;
use App\Support\TenantSettings;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/*
 * RF-05 and RNF-03: the access token and the application secret of a company never reach a log, an HTTP answer,
 * a notification, the reason of a failed message nor the trace of an exception. Every log line and every reported
 * exception of each test is collected; the arguments of the calls in the traces are kept on purpose (they are off
 * by default in the container), so a sensitive parameter left unmarked would show.
 */

const LEAK_TOKEN = 'tok-teste-123';
const LEAK_SECRET = 'seg-teste-456';

beforeEach(function () {
    $this->ignoredArgs = (string) ini_get('zend.exception_ignore_args');
    ini_set('zend.exception_ignore_args', '0');

    Http::preventStrayRequests();
    config(['services.whatsapp.graph_version' => 'v23.0']);

    $this->captured = [];

    Event::listen(MessageLogged::class, function (MessageLogged $event): void {
        $this->captured[] = $event->message.' '.loggedText($event->context);
    });

    app(ExceptionHandler::class)->reportable(function (Throwable $e): void {
        $this->captured[] = loggedText($e);
    });
});

afterEach(function () {
    ini_set('zend.exception_ignore_args', $this->ignoredArgs);
});

/**
 * What a value becomes in a log line: scalars as they are, arrays walked, exceptions as the log writes them (class,
 * message and the printed trace, with the arguments of each call), objects by their class.
 */
function loggedText(mixed $value, int $depth = 0): string
{
    if ($depth > 8) {
        return '';
    }

    return match (true) {
        $value instanceof Throwable => (string) $value.' '.loggedText($value->getPrevious(), $depth + 1),
        is_array($value) => implode(' ', array_map(fn (mixed $item, int|string $key): string => $key.'='.loggedText($item, $depth + 1), $value, array_keys($value))),
        is_object($value) => $value::class,
        is_scalar($value) => (string) $value,
        default => '',
    };
}

/**
 * Everything a value would put in a trace, down to the values of the arguments of every call, as text: scalars as they are, arrays walked, exceptions with
 * their message, their printed trace and the arguments of every call in it, objects by their class.
 */
function leakText(mixed $value, int $depth = 0): string
{
    if ($depth > 8) {
        return '';
    }

    return match (true) {
        $value instanceof SensitiveParameterValue => '[sensível]',
        $value instanceof Throwable => $value::class.' '.$value->getMessage()."\n".$value->getTraceAsString()."\n"
            .leakText(array_map(fn (array $frame): mixed => $frame['args'] ?? [], $value->getTrace()), $depth + 1)
            .leakText($value->getPrevious(), $depth + 1),
        is_array($value) => implode(' ', array_map(fn (mixed $item, int|string $key): string => $key.'='.leakText($item, $depth + 1), $value, array_keys($value))),
        is_object($value) => $value::class,
        is_scalar($value) => (string) $value,
        default => '',
    };
}

function expectNoSecretIn(string $text): void
{
    expect($text)->not->toContain(LEAK_TOKEN)->not->toContain(LEAK_SECRET);
}

function storeLeakCredentials(): void
{
    TenantSettings::setWhatsappBusinessAccountId('200000000000001');
    TenantSettings::setWhatsappToken(LEAK_TOKEN);
    TenantSettings::setWhatsappAppSecret(LEAK_SECRET);
}

/**
 * Makes the next write of the given setting break inside `TenantSettings`, as a database that failed.
 */
function failSettingWrite(string $key): void
{
    Setting::saving(function (Setting $setting) use ($key): void {
        if ($setting->key === $key) {
            throw new RuntimeException('Falha forçada ao gravar a configuração.');
        }
    });
}

/**
 * The exception the callback throws, or a test failure when it throws none.
 */
function thrownBy(Closure $callback): Throwable
{
    try {
        $callback();
    } catch (Throwable $e) {
        return $e;
    }

    throw new RuntimeException('Nenhuma exceção foi lançada.');
}

it('keeps both secrets out of the screen, its notifications and the log when saving', function () {
    loginAsAdministrator();

    $page = Livewire::test(WhatsappSettings::class)
        ->fillForm(['business_account_id' => '200000000000001', 'token' => LEAK_TOKEN, 'app_secret' => LEAK_SECRET])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(TenantSettings::whatsappToken())->toBe(LEAK_TOKEN)
        ->and(TenantSettings::whatsappAppSecret())->toBe(LEAK_SECRET);

    expectNoSecretIn($page->html().json_encode($page->snapshot).json_encode($page->effects));
    expectNoSecretIn(json_encode(session()->all()) ?: '');
    expectNoSecretIn(implode("\n", $this->captured));
});

it('keeps both secrets out of the log and the trace when saving breaks', function () {
    loginAsAdministrator();
    failSettingWrite(TenantSettings::WHATSAPP_ACCESS_TOKEN);

    $page = Livewire::test(WhatsappSettings::class)
        ->fillForm(['business_account_id' => '200000000000001', 'token' => LEAK_TOKEN, 'app_secret' => LEAK_SECRET]);

    $exception = thrownBy(fn () => $page->call('save'));
    report($exception);

    expect($exception->getMessage())->toBe('Falha forçada ao gravar a configuração.')
        ->and(TenantSettings::whatsappToken())->toBeNull();

    expectNoSecretIn((string) $exception);
    expectNoSecretIn(implode("\n", $this->captured));
});

it('keeps the token out of the screen and the log when the connection test meets an error of Meta', function () {
    loginAsAdministrator();
    storeLeakCredentials();
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid OAuth access token: '.LEAK_TOKEN, 'code' => 190]], 401)]);

    $page = Livewire::test(WhatsappSettings::class)
        ->callAction('testConnection')
        ->assertSet('connectionReport.successful', false)
        ->assertSee('Invalid OAuth access token: ***');

    Http::assertSentCount(1);

    expectNoSecretIn($page->html().json_encode($page->snapshot).json_encode($page->effects));
    expectNoSecretIn(implode("\n", $this->captured));
});

it('keeps the token out of the screen and the log when the connection test breaks', function () {
    loginAsAdministrator();
    storeLeakCredentials();
    Http::fake(fn () => throw new ConnectionException('cURL error 28 em https://graph.facebook.com/v23.0/x?access_token='.LEAK_TOKEN));

    $page = Livewire::test(WhatsappSettings::class)
        ->callAction('testConnection')
        ->assertSet('connectionReport.successful', false);

    expectNoSecretIn($page->html().json_encode($page->snapshot).json_encode($page->effects));
    expectNoSecretIn(implode("\n", $this->captured));

    app()->instance(WhatsappAccountApi::class, Mockery::mock(WhatsappAccountApi::class, function ($mock): void {
        $mock->shouldReceive('missing')->andReturn([]);
        $mock->shouldReceive('phoneNumbers')->andThrow(new RuntimeException('Quebrou lendo '.LEAK_TOKEN));
    }));

    $broken = Livewire::test(WhatsappSettings::class)
        ->callAction('testConnection')
        ->assertSet('connectionReport.successful', false);

    expectNoSecretIn($broken->html().json_encode($broken->snapshot).json_encode($broken->effects));
    expectNoSecretIn(implode("\n", $this->captured));
});

it('keeps the token out of the failed message and the log when a send fails', function (Closure $answer, DeliveryStatus $status) {
    storeLeakCredentials();
    app()->forgetInstance(WhatsappCloudApi::class);
    Http::fake(['graph.facebook.com/*' => $answer]);

    $number = WhatsappNumber::factory()->default()->create(['phone_number_id' => '100000000000001']);
    $contact = Contact::factory()->create(['phone' => '+5511999990001', 'wa_id' => '551199990001']);
    $conversation = Conversation::factory()->for($contact)->withWindowOpen($number)->create();
    $message = Message::factory()->for($conversation)->create(['type' => 'outbound', 'body' => 'Olá', 'delivery_status' => 'pending']);

    $job = new DeliverWhatsappMessage($message->id);

    try {
        app()->call([$job, 'handle']);
    } catch (Throwable $e) {
        // A failure that never reached Meta goes back to the queue; when the tries run out the job fails.
        report($e);
        $job->failed($e);
        expectNoSecretIn((string) $e);
    }

    $message->refresh();

    expect($message->delivery_status)->toBe($status);
    expectNoSecretIn((string) $message->delivery_error.json_encode($message->meta));
    expectNoSecretIn(implode("\n", $this->captured));
})->with([
    'Meta recusa o token' => [fn () => Http::response(['error' => ['message' => 'Invalid OAuth access token: '.LEAK_TOKEN, 'code' => 190]], 401), DeliveryStatus::Failed],
    'conexão quebra' => [fn () => throw new ConnectionException('Failed to connect while sending Bearer '.LEAK_TOKEN), DeliveryStatus::Failed],
]);

it('keeps the secret out of the answer and the log when the signature is wrong', function () {
    storeLeakCredentials();
    $body = metaWebhookEnvelope(['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '100000000000001']]);

    $wrong = signedMetaPost(route('webhooks.whatsapp'), $body, 'outro-segredo');
    $missing = $this->call('POST', route('webhooks.whatsapp'), [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);

    $wrong->assertStatus(401);
    $missing->assertStatus(401);

    expectNoSecretIn((string) $wrong->getContent().(string) $missing->getContent().json_encode($wrong->headers->all()));
    expectNoSecretIn(implode("\n", $this->captured));
});

it('keeps the secret out of the answer, the log and the trace when the signed webhook breaks', function () {
    storeLeakCredentials();
    app()->instance(HandleMetaWebhook::class, Mockery::mock(HandleMetaWebhook::class, function ($mock): void {
        $mock->shouldReceive('handle')->andReturnUsing(fn (): never => throw new RuntimeException('Falha forçada no webhook.'));
    }));
    $body = metaWebhookEnvelope(['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '100000000000001']]);

    $response = signedMetaPost(route('webhooks.whatsapp'), $body, LEAK_SECRET);

    $response->assertStatus(500);

    expectNoSecretIn((string) $response->getContent());
    expect(implode("\n", $this->captured))->toContain('Falha forçada no webhook.')->toContain(VerifyMetaSignature::class);
    expectNoSecretIn(implode("\n", $this->captured));
});

it('leaves the value of the token out of the trace of an exception thrown inside setWhatsappToken', function () {
    failSettingWrite(TenantSettings::WHATSAPP_ACCESS_TOKEN);

    $exception = thrownBy(fn () => TenantSettings::setWhatsappToken(LEAK_TOKEN));

    $frames = collect($exception->getTrace())->filter(fn (array $frame): bool => ($frame['function'] ?? '') === 'setWhatsappToken');

    expect($frames)->toHaveCount(1)
        ->and($frames->first()['args'] ?? [])->toHaveCount(1)
        ->and(($frames->first()['args'] ?? [])[0] ?? null)->toBeInstanceOf(SensitiveParameterValue::class);

    expectNoSecretIn(leakText($exception));
});

it('leaves the value of the secret out of the trace of an exception thrown inside VerifyMetaSignature', function () {
    storeLeakCredentials();
    failSettingWrite(TenantSettings::WHATSAPP_APP_SECRET);

    $exception = thrownBy(fn () => TenantSettings::setWhatsappAppSecret(LEAK_SECRET));

    expectNoSecretIn(leakText($exception));

    $request = Request::create(route('webhooks.whatsapp'), 'POST', [], [], [], [], '{}');
    $request->headers->set(VerifyMetaSignature::HEADER, 'sha256='.hash_hmac('sha256', '{}', LEAK_SECRET));

    $thrown = thrownBy(fn () => (new VerifyMetaSignature)->handle($request, function (): never {
        throw new RuntimeException('Falha forçada depois da assinatura.');
    }));

    $frames = collect($thrown->getTrace())->filter(fn (array $frame): bool => ($frame['class'] ?? '') === VerifyMetaSignature::class);

    expect($frames)->not->toBeEmpty();
    expectNoSecretIn(leakText($thrown));
});
