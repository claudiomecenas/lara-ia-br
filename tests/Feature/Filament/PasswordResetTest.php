<?php

use App\Models\User;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Livewire\Livewire;

test('login page links to password reset', function () {
    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('/admin/password-reset/request', false);
});

test('requesting a reset emails the user a link', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'atendente@example.test']);

    Livewire::test(RequestPasswordReset::class)
        ->fillForm(['email' => 'atendente@example.test'])
        ->call('request')
        ->assertHasNoFormErrors();

    Notification::assertSentTo($user, ResetPasswordNotification::class);
});

test('requesting a reset for an unknown email sends nothing', function () {
    Notification::fake();

    Livewire::test(RequestPasswordReset::class)
        ->fillForm(['email' => 'ninguem@example.test'])
        ->call('request');

    Notification::assertNothingSent();
});

test('the reset link sets a new password', function () {
    $user = User::factory()->create(['email' => 'atendente@example.test']);
    $token = Password::broker()->createToken($user);

    Livewire::test(ResetPassword::class, ['email' => 'atendente@example.test', 'token' => $token])
        ->fillForm(['password' => 'nova-senha-123', 'passwordConfirmation' => 'nova-senha-123'])
        ->call('resetPassword')
        ->assertHasNoFormErrors();

    expect(Hash::check('nova-senha-123', $user->fresh()?->password))->toBeTrue();
});

test('the reset email is written in portuguese', function () {
    app()->setLocale('pt_BR');
    $user = User::factory()->create(['email' => 'atendente@example.test']);
    $notification = new ResetPasswordNotification('token-de-exemplo');
    $notification->url = 'https://example.test/admin/password-reset/reset?token=token-de-exemplo';

    $mail = $notification->toMail($user);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('Redefina sua senha');
    expect($html)
        ->toContain('Redefinir senha')
        ->toContain('Olá!')
        ->toContain('60 minutos')
        ->not->toContain('Reset Password');
});

test('passwords only need eight characters, even in production', function (string $password, bool $passes) {
    app()->instance('env', 'production');

    $validator = validator(['password' => $password], ['password' => [PasswordRule::defaults()]]);

    expect($validator->passes())->toBe($passes);
})->with([
    'eight lowercase letters' => ['abcdefgh', true],
    'seven characters' => ['abcdefg', false],
]);
