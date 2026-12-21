<?php

use App\Models\PlatformUser;
use App\Models\User;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

test('the default guard is still the one of the people of the companies', function () {
    expect(config('auth.defaults.guard'))->toBe('web')
        ->and(config('auth.guards.web'))->toBe(['driver' => 'session', 'provider' => 'users'])
        ->and(config('auth.providers.users.model'))->toBe(User::class);
});

test('the platform has a guard and a provider of its own', function () {
    $provider = Auth::guard('platform')->getProvider();

    expect(config('auth.guards.platform'))->toBe(['driver' => 'session', 'provider' => 'platform_users'])
        ->and(config('auth.providers.platform_users'))->toBe(['driver' => 'eloquent', 'model' => PlatformUser::class])
        ->and($provider)->toBeInstanceOf(EloquentUserProvider::class)
        ->and($provider->getModel())->toBe(PlatformUser::class)
        ->and(Auth::guard('web')->getProvider()->getModel())->toBe(User::class);
});

test('the platform guard asks for no new key of the environment', function () {
    $config = (string) file_get_contents(config_path('auth.php'));

    preg_match_all("/env\('([A-Z_]+)'/", $config, $keys);

    expect($keys[1])->toBe(['AUTH_GUARD', 'AUTH_PASSWORD_BROKER', 'AUTH_MODEL', 'AUTH_PASSWORD_RESET_TOKEN_TABLE', 'AUTH_PASSWORD_TIMEOUT']);
});

test('a person of the platform goes through the gate without being anybody of a company', function () {
    $person = PlatformUser::factory()->create();

    expect(Gate::forUser($person)->allows('qualquer-coisa'))->toBeFalse();
});

test('the Super Admin of a company still passes every check, and nobody else does', function () {
    $attendant = loginAsAttendant();
    $superAdmin = loginAsSuperAdmin();

    expect(Gate::forUser($superAdmin)->allows('qualquer-coisa'))->toBeTrue()
        ->and(Gate::forUser($attendant)->allows('qualquer-coisa'))->toBeFalse();
});
