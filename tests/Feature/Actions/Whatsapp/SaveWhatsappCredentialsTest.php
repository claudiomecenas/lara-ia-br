<?php

use App\Actions\Whatsapp\SaveWhatsappCredentials;
use App\Actions\Whatsapp\WhatsappActionNotAllowed;
use App\Models\Setting;
use App\Support\TenantSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * @return array{account: ?string, token: ?string, secret: ?string}
 */
function savedWhatsappCredentials(): array
{
    return [
        'account' => TenantSettings::whatsappBusinessAccountId(),
        'token' => TenantSettings::whatsappToken(),
        'secret' => TenantSettings::whatsappAppSecret(),
    ];
}

it('saves the account, the token and the app secret', function () {
    app(SaveWhatsappCredentials::class)->handle('200000000000001', 'tok-teste-123', 'seg-teste-456');

    expect(savedWhatsappCredentials())->toBe(['account' => '200000000000001', 'token' => 'tok-teste-123', 'secret' => 'seg-teste-456'])
        ->and(DB::table('settings')->where('key', 'whatsapp_token')->value('value'))->not->toContain('tok-teste-123')
        ->and(DB::table('settings')->where('key', 'whatsapp_app_secret')->value('value'))->not->toContain('seg-teste-456');
});

it('saves the account alone when the company has no token and no app secret yet', function () {
    app(SaveWhatsappCredentials::class)->handle('200000000000001', null, null);

    expect(savedWhatsappCredentials())->toBe(['account' => '200000000000001', 'token' => null, 'secret' => null])
        ->and(Setting::query()->whereNot('key', TenantSettings::AI_ENABLED)->count())->toBe(1);
});

it('keeps the stored token and app secret when they come empty, changing only the account', function (?string $empty) {
    app(SaveWhatsappCredentials::class)->handle('200000000000001', 'tok-teste-123', 'seg-teste-456');

    app(SaveWhatsappCredentials::class)->handle('200000000000002', $empty, $empty);

    expect(savedWhatsappCredentials())->toBe(['account' => '200000000000002', 'token' => 'tok-teste-123', 'secret' => 'seg-teste-456']);
})->with(['null' => null, 'empty text' => '', 'only spaces' => '   ']);

it('replaces each secret on its own', function () {
    app(SaveWhatsappCredentials::class)->handle('200000000000001', 'tok-teste-123', 'seg-teste-456');

    app(SaveWhatsappCredentials::class)->handle('200000000000001', 'tok-novo', null);
    expect(savedWhatsappCredentials())->toBe(['account' => '200000000000001', 'token' => 'tok-novo', 'secret' => 'seg-teste-456']);

    app(SaveWhatsappCredentials::class)->handle('200000000000001', '', 'seg-novo');
    expect(savedWhatsappCredentials())->toBe(['account' => '200000000000001', 'token' => 'tok-novo', 'secret' => 'seg-novo']);
});

it('makes a replaced token valid on the very next read', function () {
    $action = app(SaveWhatsappCredentials::class);

    $action->handle('200000000000001', 'T1', null);
    expect(TenantSettings::whatsappToken())->toBe('T1');

    $action->handle('200000000000001', 'T2', null);

    expect(TenantSettings::whatsappToken())->toBe('T2')
        ->and(Setting::query()->where('key', 'whatsapp_token')->count())->toBe(1);
});

it('drops the spaces pasted around the values', function () {
    app(SaveWhatsappCredentials::class)->handle(" 200000000000001\n", '  tok-teste-123 ', "seg-teste-456\n");

    expect(savedWhatsappCredentials())->toBe(['account' => '200000000000001', 'token' => 'tok-teste-123', 'secret' => 'seg-teste-456']);
});

it('accepts an account of up to 40 digits', function () {
    app(SaveWhatsappCredentials::class)->handle(str_repeat('9', 40), null, null);

    expect(TenantSettings::whatsappBusinessAccountId())->toBe(str_repeat('9', 40));
});

it('refuses an account that is not only digits, up to 40, and changes nothing', function (string $account) {
    app(SaveWhatsappCredentials::class)->handle('200000000000001', 'tok-teste-123', 'seg-teste-456');

    expect(fn () => app(SaveWhatsappCredentials::class)->handle($account, 'tok-novo', 'seg-novo'))
        ->toThrow(WhatsappActionNotAllowed::class, 'O identificador da conta do WhatsApp deve ter só números, com até 40 dígitos.')
        ->and(savedWhatsappCredentials())->toBe(['account' => '200000000000001', 'token' => 'tok-teste-123', 'secret' => 'seg-teste-456']);
})->with([
    'with a letter' => ['20000000000000A'],
    'empty' => [''],
    'only spaces' => ['  '],
    'with a dash' => ['2000-0000'],
    'with a space inside' => ['2000 0001'],
    'digits and a line break inside' => ["2000\n0001"],
    '41 digits' => [str_repeat('9', 41)],
    'digits of another script' => ['٢٠٠٠٠٠'],
]);

it('keeps the token and the app secret out of the refusal', function () {
    try {
        app(SaveWhatsappCredentials::class)->handle('conta-invalida', 'tok-teste-123', 'seg-teste-456');
        $this->fail('A conta inválida deveria ter sido recusada.');
    } catch (WhatsappActionNotAllowed $exception) {
        $trace = json_encode($exception->getTrace(), JSON_PARTIAL_OUTPUT_ON_ERROR).$exception->getTraceAsString().$exception->getMessage();

        expect($trace)->not->toContain('tok-teste-123')->not->toContain('seg-teste-456');
    }
});

it('writes nothing to the log', function () {
    Log::spy();

    app(SaveWhatsappCredentials::class)->handle('200000000000001', 'tok-teste-123', 'seg-teste-456');

    Log::shouldNotHaveReceived('log');
    foreach (['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'] as $level) {
        Log::shouldNotHaveReceived($level);
    }
});

it('has no way to remove a credential and takes no company', function () {
    $class = new ReflectionClass(SaveWhatsappCredentials::class);
    $public = array_map(fn (ReflectionMethod $method): string => $method->getName(), $class->getMethods(ReflectionMethod::IS_PUBLIC));
    $parameters = array_map(fn (ReflectionParameter $parameter): string => $parameter->getName(), $class->getMethod('handle')->getParameters());

    expect($public)->toBe(['handle'])
        ->and($parameters)->toBe(['businessAccountId', 'token', 'appSecret'])
        ->and((string) file_get_contents((string) $class->getFileName()))
        ->not->toContain('forget')
        ->not->toContain('delete')
        ->not->toContain('Tenant ');
});

it('cannot save outside of a company', function () {
    tenancy()->end();

    expect(fn () => app(SaveWhatsappCredentials::class)->handle('200000000000001', 'tok-teste-123', 'seg-teste-456'))
        ->toThrow(RuntimeException::class, 'Nenhuma empresa iniciada para gravar a configuração.');
});
