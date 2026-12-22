<?php

use App\Actions\Platform\CreatePlatformUser;
use App\Models\PlatformUser;
use App\Support\PlatformCredentials;
use App\Support\TenantUrl;
use Illuminate\Hashing\HashManager;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;

/*
 * The commands are only ever run here, never in the local environment.
 */

/**
 * Runs a command of the platform, checks the vocabulary of what it wrote and hands back the exit code and
 * the output.
 *
 * @param  array<string, string|bool>  $arguments
 * @return array{0: int, 1: string}
 */
function runPlatformCommand(string $command, array $arguments): array
{
    $exitCode = Artisan::call($command, $arguments);
    $output = Artisan::output();

    expect(mb_strtolower($output))->not->toContain('tenant')->not->toContain('inquilino');

    return [$exitCode, $output];
}

/**
 * The password the command printed.
 */
function shownPassword(string $output): string
{
    expect(preg_match_all('/^Senha: (\S+)$/mu', $output, $found))->toBe(1);

    return $found[1][0];
}

/**
 * Collects every line written to the log from here on: message, context and trace of the exception.
 *
 * @return ArrayObject<int, string>
 */
function collectLogLines(): ArrayObject
{
    /** @var ArrayObject<int, string> $lines */
    $lines = new ArrayObject;

    Event::listen(MessageLogged::class, function (MessageLogged $event) use ($lines): void {
        $exception = $event->context['exception'] ?? null;

        $lines->append($event->message.' '.json_encode($event->context).' '.($exception instanceof Throwable ? (string) $exception : ''));
    });

    return $lines;
}

test('platform:user creates the person and shows once how to get in', function () {
    $log = collectLogLines();

    [$exitCode, $output] = runPlatformCommand('platform:user', ['name' => 'Ana Inventada', 'email' => 'ana@example.com']);

    $person = PlatformUser::query()->sole();
    $password = shownPassword($output);

    expect($exitCode)->toBe(0)
        ->and($person->only(['name', 'email']))->toBe(['name' => 'Ana Inventada', 'email' => 'ana@example.com'])
        ->and(Hash::check($password, $person->password))->toBeTrue()
        ->and($output)->toContain('E-mail: ana@example.com')
        ->toContain('Endereço: '.TenantUrl::central().'/plataforma')
        ->toContain('não é mostrada de novo')
        ->toContain('primeiro acesso')
        ->and(implode("\n", $log->getArrayCopy()))->not->toContain($password);
});

test('platform:user refuses a value, names the field and creates nobody', function (string $name, string $email, string $field) {
    PlatformUser::factory()->create(['email' => 'ana@example.com']);

    [$exitCode, $output] = runPlatformCommand('platform:user', ['name' => $name, 'email' => $email]);

    expect($exitCode)->toBe(1)
        ->and($output)->toContain("\"{$field}\"")
        ->not->toContain('Senha:')
        ->and(PlatformUser::query()->count())->toBe(1);
})->with([
    'e-mail already used' => ['Outra Ana', ' Ana@Example.COM ', 'e-mail'],
    'invalid e-mail' => ['Bia Inventada', 'nao-e-email', 'e-mail'],
    'empty name' => ['', 'bia@example.com', 'nome'],
]);

test('platform:user-reset changes only what was asked and ends the sessions', function (bool $newPassword, bool $resetTwoFactor) {
    $log = collectLogLines();
    $person = PlatformUser::factory()->withAppAuthentication()->create(['email' => 'ana@example.com', 'password' => 'senha-antiga']);
    $sessions = DB::connection((string) config('tenancy.database.central_connection'))->table('sessions');
    $sessions->insert(['id' => 'sessao-inventada', 'user_id' => $person->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);

    [$exitCode, $output] = runPlatformCommand('platform:user-reset', [
        'email' => 'ANA@example.com',
        '--new-password' => $newPassword,
        '--reset-2fa' => $resetTwoFactor,
    ]);

    $person->refresh();

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('sessões abertas')
        ->toContain('E-mail: ana@example.com')
        ->and($sessions->count())->toBe(0)
        ->and(Hash::check('senha-antiga', $person->password))->toBe(! $newPassword)
        ->and($person->app_authentication_secret === null)->toBe($resetTwoFactor)
        ->and(str_contains($output, 'Senha:'))->toBe($newPassword)
        ->and(str_contains($output, 'não é mostrada de novo'))->toBe($newPassword)
        ->and(str_contains($output, 'autenticador'))->toBe($resetTwoFactor);

    if ($newPassword) {
        $password = shownPassword($output);

        expect(Hash::check($password, $person->password))->toBeTrue()
            ->and(implode("\n", $log->getArrayCopy()))->not->toContain($password);
    }
})->with([
    'new password' => [true, false],
    'two factor' => [false, true],
    'both' => [true, true],
]);

test('platform:user-reset without an option is refused and changes nothing', function () {
    $person = PlatformUser::factory()->withAppAuthentication()->create(['email' => 'ana@example.com']);
    $before = $person->refresh()->getRawOriginal();

    [$exitCode, $output] = runPlatformCommand('platform:user-reset', ['email' => 'ana@example.com']);

    expect($exitCode)->toBe(1)
        ->and($output)->toContain('--new-password')->toContain('--reset-2fa')
        ->and($person->refresh()->getRawOriginal())->toBe($before);
});

test('platform:user-reset refuses an e-mail of nobody and creates nobody', function (string $option) {
    [$exitCode, $output] = runPlatformCommand('platform:user-reset', ['email' => 'ana@example.com', $option => true]);

    expect($exitCode)->toBe(1)
        ->and($output)->toContain('"e-mail"')
        ->not->toContain('Senha:')
        ->and(PlatformUser::query()->count())->toBe(0);
})->with(['--new-password', '--reset-2fa']);

test('a failure after the password was generated leaves it out of the log and of the trace', function () {
    $log = collectLogLines();
    // Short on purpose: PHP cuts long arguments in a trace, and a cut password would pass unnoticed.
    $password = 'SenhaCurta1';

    $this->app->instance(CreatePlatformUser::class, new class($password) extends CreatePlatformUser
    {
        public function __construct(#[SensitiveParameter] private readonly string $password) {}

        public function handle(string $name, string $email): PlatformCredentials
        {
            return $this->failWith(new PlatformCredentials($email, $this->password), $this->password);
        }

        private function failWith(PlatformCredentials $credentials, #[SensitiveParameter] string $password): never
        {
            throw new RuntimeException('forced failure for '.$credentials->email);
        }
    });

    try {
        Artisan::call('platform:user', ['name' => 'Ana Inventada', 'email' => 'ana@example.com']);
        $this->fail('The command swallowed the failure.');
    } catch (RuntimeException $failure) {
        report($failure);
    }

    expect(implode("\n", $log->getArrayCopy()))->toContain('forced failure')->not->toContain($password)
        ->and(Artisan::output())->not->toContain($password);
});

test('a real failure while saving the person leaves the generated password out of the log', function () {
    $log = collectLogLines();
    $hasher = new class(app()) extends HashManager
    {
        public ?string $plain = null;

        public function make(#[SensitiveParameter] $value, array $options = []): string
        {
            $this->plain = $value;

            return parent::make($value, $options);
        }
    };
    Hash::swap($hasher);
    PlatformUser::creating(fn () => throw new RuntimeException('forced failure: saving'));

    try {
        Artisan::call('platform:user', ['name' => 'Ana Inventada', 'email' => 'ana@example.com']);
        $this->fail('The command swallowed the failure.');
    } catch (RuntimeException $failure) {
        report($failure);
    }

    // The trace shows at most the first 15 characters of an argument.
    expect($hasher->plain)->toBeString()
        ->and(implode("\n", $log->getArrayCopy()))->toContain('forced failure: saving')->not->toContain(substr((string) $hasher->plain, 0, 15));
});
