<?php

use App\Models\PlatformUser;
use Filament\Panel;
use Illuminate\Database\Connection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * The central connection, reached without the model under test.
 */
function centralConnectionForPeople(): Connection
{
    return DB::connection((string) config('tenancy.database.central_connection'));
}

test('the table has the columns of the contract: no remember token and no recovery codes', function () {
    expect(Schema::connection(centralConnectionForPeople()->getName())->getColumnListing('platform_users'))
        ->toBe(['id', 'name', 'email', 'password', 'app_authentication_secret', 'created_at', 'updated_at']);
});

test('the e-mail is stored in lower case and without spaces around it', function () {
    $person = PlatformUser::query()->create([
        'name' => 'Ana Inventada',
        'email' => ' Ana@Example.COM ',
        'password' => 'senha-inventada',
    ]);

    expect(centralConnectionForPeople()->table('platform_users')->where('id', $person->id)->value('email'))->toBe('ana@example.com');
});

test('the database itself refuses a second row with the same e-mail', function () {
    PlatformUser::factory()->create(['email' => 'ana@example.com']);

    expect(fn () => centralConnectionForPeople()->transaction(
        fn () => centralConnectionForPeople()->table('platform_users')->insert(['name' => 'Outra Ana', 'email' => 'ana@example.com', 'password' => 'x']),
    ))->toThrow(UniqueConstraintViolationException::class);

    expect(PlatformUser::query()->count())->toBe(1);
});

test('the password is stored only as a hash', function () {
    $person = PlatformUser::factory()->create(['password' => 'senha-inventada']);

    $stored = (string) centralConnectionForPeople()->table('platform_users')->where('id', $person->id)->value('password');

    expect($stored)->not->toContain('senha-inventada')
        ->and(Hash::check('senha-inventada', $stored))->toBeTrue();
});

test('the secret of the authenticator is encrypted at rest and read back the same', function () {
    $person = PlatformUser::factory()->create();

    expect($person->getAppAuthenticationSecret())->toBeNull();

    $person->saveAppAuthenticationSecret('SEGREDOINVENTADO234');

    $stored = (string) centralConnectionForPeople()->table('platform_users')->where('id', $person->id)->value('app_authentication_secret');

    expect($stored)->not->toBe('')
        ->not->toContain('SEGREDOINVENTADO234')
        ->and(PlatformUser::query()->findOrFail($person->id)->getAppAuthenticationSecret())->toBe('SEGREDOINVENTADO234');

    $person->saveAppAuthenticationSecret(null);

    expect(centralConnectionForPeople()->table('platform_users')->where('id', $person->id)->value('app_authentication_secret'))->toBeNull();
});

test('the password and the secret of the authenticator stay out of the serialized person', function () {
    expect(PlatformUser::factory()->withAppAuthentication()->create()->toArray())
        ->not->toHaveKeys(['password'])
        ->not->toHaveKeys(['app_authentication_secret']);
});

test('the authenticator shows the e-mail of the person', function () {
    expect(PlatformUser::factory()->create(['email' => 'ana@example.com'])->getAppAuthenticationHolderName())->toBe('ana@example.com');
});

test('with a company started the person is still written to and read from the central database', function () {
    expect(tenant()?->getTenantKey())->toBe('principal');

    $person = PlatformUser::factory()->create();

    expect($person->getConnectionName())->toBe(centralConnectionForPeople()->getName())
        ->and(centralConnectionForPeople()->table('platform_users')->where('id', $person->id)->exists())->toBeTrue()
        ->and(PlatformUser::query()->find($person->id)?->email)->toBe($person->email)
        ->and(Schema::hasTable('platform_users'))->toBeFalse();
});

test('the person opens only the panel of the platform', function (string $panel, bool $allowed) {
    expect(PlatformUser::factory()->make()->canAccessPanel(Panel::make()->id($panel)))->toBe($allowed);
})->with([
    'platform' => ['platform', true],
    'panel of the companies' => ['admin', false],
]);

test('there is no remember token to read or write', function () {
    $person = PlatformUser::factory()->create();

    $person->setRememberToken('token-inventado');

    expect($person->getRememberToken())->toBeNull()
        ->and($person->isDirty())->toBeFalse();
});
