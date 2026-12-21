<?php

use App\Actions\Platform\ResetPlatformUserPassword;
use App\Actions\Platform\ResetPlatformUserTwoFactor;
use App\Filament\Platform\Auth\Login;
use App\Models\PlatformUser;
use Filament\Actions\Testing\TestAction;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Pages\SetUpRequiredMultiFactorAuthentication;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\HostBrowser;
use Tests\Support\TestCache;

/**
 * The page that sets up the authenticator, the only one a person without it reaches.
 */
function setUpUrl(): string
{
    return centralUrl(route('filament.platform.auth.multi-factor-authentication.set-up-required', absolute: false));
}

/**
 * The login form of the platform, filled with the e-mail and the password and sent.
 */
function submitPlatformLogin(string $email = 'ana@example.com', string $password = 'password', ?Testable $form = null): Testable
{
    Filament::setCurrentPanel('platform');

    return ($form ?? Livewire::test(Login::class))
        ->fillForm(['email' => $email, 'password' => $password])
        ->call('authenticate');
}

/**
 * Opens the set up of the authenticator for the person already past the password.
 */
function openAuthenticatorSetUp(): Testable
{
    return Livewire::test(SetUpRequiredMultiFactorAuthentication::class)
        ->mountAction(TestAction::make('setUpAppAuthentication')->schemaComponent('app', 'content'));
}

/**
 * The secret offered by the set up open on the screen.
 */
function offeredSecret(Testable $setUp): string
{
    return decrypt($setUp->instance()->mountedActions[0]['arguments']['encrypted'])['secret'];
}

/**
 * The notice of the limit of attempts, a whole minute before the next one (the clock of the test is stopped).
 */
function waitNotice(): string
{
    return __('filament-panels::auth/pages/login.notifications.throttled.title', ['seconds' => 60, 'minutes' => 1]);
}

/**
 * The names of the cookies of an answer.
 *
 * @param  TestResponse<Response>  $response
 * @return list<string>
 */
function cookieNames(TestResponse $response): array
{
    return array_values(array_map(fn ($cookie): string => $cookie->getName(), $response->headers->getCookies()));
}

/*
|--------------------------------------------------------------------------
| Nothing opens before the authenticator is set up (RF-18, RF-30, UI-02)
|--------------------------------------------------------------------------
*/

test('a person without the authenticator is past the password only to set it up', function () {
    $person = platformPerson(withTwoFactor: false);
    $browser = new HostBrowser($this);

    $browser->get(platformUrl('/login'))->assertOk();
    $browser->update(Login::class, ['data.email' => $person->email, 'data.password' => 'password'], 'authenticate')->assertOk();

    expect(auth('platform')->id())->toBe($person->id);

    $browser->get(platformUrl())->assertRedirect(setUpUrl());

    expect((string) $browser->get(setUpUrl())->assertOk()->headers->get('Cache-Control'))->toContain('no-store');
});

test('every page of the panel asks for the authenticator, but the set up itself', function () {
    signInToPlatform(platformPerson(withTwoFactor: false));

    foreach ([...Filament::getPanel('platform')->getPages(), ...Filament::getPanel('platform')->getResources()] as $page) {
        $response = $this->get(centralUrl($page::getUrl(isAbsolute: false, panel: 'platform')))->assertRedirect(setUpUrl());

        expect((string) $response->getContent())->not->toContain((string) $this->a->name);
    }
});

test('the set up shows the image, the key and the field of the code, and no recovery codes', function () {
    signInToPlatform(platformPerson(withTwoFactor: false));

    $setUp = openAuthenticatorSetUp()->assertActionMounted(TestAction::make('setUpAppAuthentication')->schemaComponent('app', 'content'));

    // The dialog is drawn apart from the rest of the page.
    expect($setUp->effects['partials']['action-modals'])
        ->toContain('src="data:image/')
        ->toContain(offeredSecret($setUp))
        ->toContain(e(__('filament-panels::auth/multi-factor/app/actions/set-up.modal.form.code.label')))
        ->not->toContain(e(__('filament-panels::auth/multi-factor/app/actions/set-up.modal.content.recovery_codes.instruction')));

    $provider = Filament::getPanel('platform')->getMultiFactorAuthenticationProviders()['app'];

    expect($provider)->toBeInstanceOf(AppAuthentication::class)
        ->and($provider->isRecoverable())->toBeFalse()
        ->and($provider->getBrandName())->toBe(config('app.name'))
        ->and(Filament::getPanel('platform')->isMultiFactorAuthenticationRequired())->toBeTrue();
});

test('a wrong code does not set the authenticator up, and the right one opens the panel', function () {
    $person = platformPerson(withTwoFactor: false);
    signInToPlatform($person);

    $setUp = openAuthenticatorSetUp();
    $code = app(AppAuthentication::class)->getCurrentCode($person, offeredSecret($setUp));

    $setUp->fillForm(['code' => $code === '000000' ? '111111' : '000000', 'password' => 'password'])
        ->callMountedAction()
        ->assertHasFormErrors(['code']);

    expect($person->refresh()->getAppAuthenticationSecret())->toBeNull();

    $secret = offeredSecret($setUp);

    $setUp->fillForm(['code' => $code, 'password' => 'password'])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->callAction(TestAction::make('continue')->schemaComponent(schema: 'content'))
        ->assertRedirect(Filament::getPanel('platform')->getUrl());

    expect($person->refresh()->getAppAuthenticationSecret())->toBe($secret);

    signInToPlatform($person);
    $this->get(platformUrl())->assertOk();
});

/*
|--------------------------------------------------------------------------
| The code is asked at every login (RF-16, RF-19)
|--------------------------------------------------------------------------
*/

test('the password without the code, or with a wrong one, signs nobody in; with the right one it does, at every login', function () {
    $person = platformPerson();
    $browser = new HostBrowser($this);
    $wrong = platformCode($person) === '000000' ? '111111' : '000000';

    $browser->get(platformUrl('/login'))->assertOk();
    $browser->update(Login::class, ['data.email' => $person->email, 'data.password' => 'password'], 'authenticate')->assertOk();

    expect(auth('platform')->check())->toBeFalse();

    $refused = $browser->update(Login::class, ['data.multiFactor.app.code' => $wrong], 'authenticate')->assertOk();

    expect((string) $refused->json('components.0.effects.html'))->toContain(e(__('filament-panels::auth/multi-factor/app/provider.login_form.code.messages.invalid')))
        ->and(auth('platform')->check())->toBeFalse();

    $browser->get(platformUrl())->assertRedirect(platformUrl('/login'));

    // Twice, leaving in between: the second login asks for the code as the first did.
    foreach ([0, 1] as $ahead) {
        $browser->get(platformUrl('/login'))->assertOk();
        $answer = enterPlatform($browser, $person, ahead: $ahead);

        expect(auth('platform')->id())->toBe($person->id)
            ->and(array_filter(cookieNames($answer), fn (string $name): bool => str_starts_with($name, 'remember_')))->toBe([]);

        $browser->get(platformUrl())->assertOk();
        $browser->post(platformUrl('/logout'))->assertRedirect();
        $browser->get(platformUrl())->assertRedirect(platformUrl('/login'));
    }
});

/*
|--------------------------------------------------------------------------
| The limit of attempts (RF-15, RNF-04)
|--------------------------------------------------------------------------
*/

test('the sixth password in the same minute is not even checked', function () {
    $this->freezeSecond();
    platformPerson(withTwoFactor: false);

    $form = null;

    foreach (range(1, 5) as $attempt) {
        $form = submitPlatformLogin(password: 'senha-errada', form: $form)->assertHasFormErrors(['email']);
    }

    // The right password: refused by the limit, not by the credentials.
    submitPlatformLogin(form: $form)
        ->assertNotified(waitNotice())
        ->assertNoRedirect();

    expect(auth('platform')->check())->toBeFalse();

    // With the count of the minute gone, the same form signs in: the password was right.
    TestCache::flush();

    submitPlatformLogin(form: $form)->assertHasNoFormErrors();

    expect(auth('platform')->check())->toBeTrue();
});

test('the sixth code in the same minute is not even checked', function () {
    $this->freezeSecond();
    $person = platformPerson();
    $wrong = platformCode($person) === '000000' ? '111111' : '000000';
    $form = submitPlatformLogin()->assertHasNoFormErrors();

    foreach (range(1, 5) as $attempt) {
        $form->set('data.multiFactor.app.code', $wrong)
            ->call('authenticate')
            ->assertHasErrors(['data.multiFactor.app.code']);
    }

    // The right code: refused by the limit.
    $form->set('data.multiFactor.app.code', platformCode($person))
        ->call('authenticate')
        ->assertNotified(waitNotice())
        ->assertNoRedirect();

    expect(auth('platform')->check())->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| Letting a person back in ends the sessions (RF-20, RF-20a)
|--------------------------------------------------------------------------
*/

test('a new password or a new authenticator ends the sessions of the person, and only of that one', function (string $action) {
    config(['session.driver' => 'database']);

    $ana = platformPerson();
    $other = platformPerson(attributes: ['name' => 'Caio Inventado', 'email' => 'caio@example.com']);

    [$browserOfAna, $browserOfOther] = [new HostBrowser($this), new HostBrowser($this)];

    foreach ([[$browserOfAna, $ana], [$browserOfOther, $other]] as [$browser, $person]) {
        $browser->get(platformUrl('/login'))->assertOk();
        enterPlatform($browser, $person);
        $browser->get(platformUrl())->assertOk();
    }

    app($action)->handle('ana@example.com');

    $browserOfAna->get(platformUrl())->assertRedirect(platformUrl('/login'));

    expect(auth('platform')->check())->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $ana->id)->count())->toBe(0);

    $browserOfOther->get(platformUrl())->assertOk();

    expect(auth('platform')->id())->toBe($other->id);
})->with([
    'new password' => [ResetPlatformUserPassword::class],
    'authenticator erased' => [ResetPlatformUserTwoFactor::class],
]);

test('after the authenticator is erased, a code of the old one is worth nothing and the new one is', function () {
    $person = platformPerson();
    $old = (string) $person->getAppAuthenticationSecret();

    app(ResetPlatformUserTwoFactor::class)->handle($person->email);

    // The password leads to the set up, with no code asked: there is no authenticator to ask it from.
    submitPlatformLogin()->assertHasNoFormErrors()->assertRedirect(Filament::getPanel('platform')->getUrl());

    $person = PlatformUser::query()->findOrFail($person->id);
    signInToPlatform($person);
    $this->get(platformUrl())->assertRedirect(setUpUrl());

    $setUp = openAuthenticatorSetUp()
        ->fillForm(['code' => app(AppAuthentication::class)->getCurrentCode($person, $old), 'password' => 'password'])
        ->callMountedAction()
        ->assertHasFormErrors(['code']);

    $new = offeredSecret($setUp);

    $setUp->fillForm(['code' => app(AppAuthentication::class)->getCurrentCode($person, $new), 'password' => 'password'])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($person->refresh()->getAppAuthenticationSecret())->toBe($new)->not->toBe($old);

    HostBrowser::forgetRequest();

    submitPlatformLogin()
        ->set('data.multiFactor.app.code', app(AppAuthentication::class)->getCurrentCode($person, $old))
        ->call('authenticate')
        ->assertHasErrors(['data.multiFactor.app.code']);

    expect(auth('platform')->check())->toBeFalse();

    $browser = new HostBrowser($this);
    $browser->get(platformUrl('/login'))->assertOk();
    enterPlatform($browser, $person, ahead: 1);

    expect(auth('platform')->id())->toBe($person->id);
});

test('no domain is written by hand in this file', function () {
    $source = (string) file_get_contents(__FILE__);

    expect($source)->not->toContain((string) config('tenancy.product_domain'))
        ->not->toMatch('~https?://[a-z0-9]~i');
});
