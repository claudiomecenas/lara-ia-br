<?php

use App\Actions\Platform\PlatformActionNotAllowed;
use App\Actions\Platform\ResetPlatformUserPassword;
use App\Actions\Platform\ResetPlatformUserTwoFactor;
use App\Models\PlatformUser;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * The sessions of the central domain.
 */
function centralSessions(): Builder
{
    return DB::connection((string) config('tenancy.database.central_connection'))->table('sessions');
}

function openCentralSession(string $id, PlatformUser $person): void
{
    centralSessions()->insert(['id' => $id, 'user_id' => $person->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
}

dataset('actions that let a person back in', [
    'new password' => [ResetPlatformUserPassword::class],
    'two factor' => [ResetPlatformUserTwoFactor::class],
]);

test('a new password replaces the old one and keeps the authenticator', function () {
    $person = PlatformUser::factory()->withAppAuthentication()->create(['email' => 'ana@example.com', 'password' => 'senha-antiga']);
    $secret = $person->app_authentication_secret;

    $credentials = app(ResetPlatformUserPassword::class)->handle('ana@example.com');

    $person->refresh();

    expect($credentials->email)->toBe('ana@example.com')
        ->and(strlen($credentials->password))->toBe(24)
        ->and(Hash::check($credentials->password, $person->password))->toBeTrue()
        ->and(Hash::check('senha-antiga', $person->password))->toBeFalse()
        ->and($person->app_authentication_secret)->toBe($secret)
        ->and(PlatformUser::query()->count())->toBe(1);
});

test('resetting the two factor erases the secret and keeps the password', function () {
    $person = PlatformUser::factory()->withAppAuthentication()->create(['email' => 'ana@example.com', 'password' => 'senha-inventada']);

    app(ResetPlatformUserTwoFactor::class)->handle('ana@example.com');

    $person->refresh();

    expect($person->app_authentication_secret)->toBeNull()
        ->and(Hash::check('senha-inventada', $person->password))->toBeTrue();
});

test('the person is found whatever the capitals and the spaces of the e-mail', function (string $action) {
    $person = PlatformUser::factory()->withAppAuthentication()->create(['email' => 'ana@example.com']);
    $before = $person->only(['password', 'app_authentication_secret']);

    app($action)->handle(' ANA@example.com ');

    expect($person->refresh()->only(['password', 'app_authentication_secret']))->not->toBe($before);
})->with('actions that let a person back in');

test('an e-mail of nobody is refused, and nobody is created nor changed', function (string $action) {
    $other = PlatformUser::factory()->withAppAuthentication()->create(['email' => 'outra@example.com']);
    $before = $other->refresh()->getRawOriginal();

    expect(fn () => app($action)->handle('ana@example.com'))
        ->toThrow(function (PlatformActionNotAllowed $refusal): void {
            expect($refusal->field)->toBe('e-mail')
                ->and($refusal->getMessage())->toContain('"e-mail"');
        });

    expect(PlatformUser::query()->count())->toBe(1)
        ->and($other->refresh()->getRawOriginal())->toBe($before);
})->with('actions that let a person back in');

test('every central session of the person ends, and only theirs', function (string $action) {
    $person = PlatformUser::factory()->create(['email' => 'ana@example.com']);
    $other = PlatformUser::factory()->create();

    openCentralSession('primeira-da-ana', $person);
    openCentralSession('segunda-da-ana', $person);
    openCentralSession('da-outra', $other);

    // A person of the company may have the same id: the session of the company is not the platform's to end.
    DB::table('sessions')->insert(['id' => 'da-empresa', 'user_id' => $person->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);

    app($action)->handle('ana@example.com');

    expect(centralSessions()->pluck('id')->all())->toBe(['da-outra'])
        ->and(DB::table('sessions')->pluck('id')->all())->toBe(['da-empresa']);
})->with('actions that let a person back in');
