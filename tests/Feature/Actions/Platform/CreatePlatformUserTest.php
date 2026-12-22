<?php

use App\Actions\Platform\CreatePlatformUser;
use App\Actions\Platform\PlatformActionNotAllowed;
use App\Models\PlatformUser;
use App\Support\PlatformCredentials;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

test('creates the person and hands back the password that works', function () {
    $credentials = app(CreatePlatformUser::class)->handle(' Ana Inventada ', ' Ana@Example.COM ');

    $person = PlatformUser::query()->sole();

    expect($person->name)->toBe('Ana Inventada')
        ->and($person->email)->toBe('ana@example.com')
        ->and($person->app_authentication_secret)->toBeNull()
        ->and($credentials->email)->toBe('ana@example.com')
        ->and(strlen($credentials->password))->toBe(24)
        ->and(Hash::check($credentials->password, $person->password))->toBeTrue();
});

test('refuses an e-mail that already belongs to a person of the platform', function (string $email) {
    PlatformUser::factory()->create(['email' => 'ana@example.com']);

    expect(fn () => app(CreatePlatformUser::class)->handle('Outra Ana', $email))
        ->toThrow(function (PlatformActionNotAllowed $refusal): void {
            expect($refusal->field)->toBe('e-mail')
                ->and($refusal->getMessage())->toContain('"e-mail"')->toContain('já é de uma pessoa da plataforma');
        });

    expect(PlatformUser::query()->count())->toBe(1);
})->with([
    'the same' => ['ana@example.com'],
    'with capitals and spaces' => [' Ana@Example.COM '],
]);

test('an e-mail taken between the check and the insert is refused the same way', function () {
    PlatformUser::creating(function (): void {
        DB::connection((string) config('tenancy.database.central_connection'))->table('platform_users')
            ->insert(['name' => 'Quem chegou antes', 'email' => 'ana@example.com', 'password' => 'x']);
    });

    expect(fn () => app(CreatePlatformUser::class)->handle('Ana Inventada', 'ana@example.com'))
        ->toThrow(PlatformActionNotAllowed::class, '"e-mail"');
});

test('refuses an invalid value, names the field and creates nothing', function (string $name, string $email, string $field) {
    expect(fn () => app(CreatePlatformUser::class)->handle($name, $email))
        ->toThrow(function (PlatformActionNotAllowed $refusal) use ($field): void {
            expect($refusal->field)->toBe($field)
                ->and($refusal->getMessage())->toContain("\"{$field}\"");
        });

    expect(PlatformUser::query()->count())->toBe(0);
})->with([
    'empty name' => ['', 'ana@example.com', 'nome'],
    'name of spaces' => ['   ', 'ana@example.com', 'nome'],
    'name too long' => [str_repeat('a', 256), 'ana@example.com', 'nome'],
    'empty e-mail' => ['Ana Inventada', '', 'e-mail'],
    'not an e-mail' => ['Ana Inventada', 'nao-e-email', 'e-mail'],
    'e-mail too long' => ['Ana Inventada', str_repeat('a', 250).'@example.com', 'e-mail'],
]);

test('the password of the credentials is hidden from the traces of exceptions', function () {
    $parameter = new ReflectionParameter([PlatformCredentials::class, '__construct'], 'password');

    expect($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
});
