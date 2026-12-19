<?php

use App\Enums\NotifyScope;
use App\Filament\Auth\EditProfile;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

it('gives new users the default alert preferences', function () {
    $user = User::factory()->create()->refresh();

    expect($user->notify_scope)->toBe(NotifyScope::Mine)
        ->and($user->sound_enabled)->toBeTrue()
        ->and($user->browser_notifications_enabled)->toBeTrue()
        ->and(NotifyScope::All->label())->toBe('Todas as novas mensagens')
        ->and(NotifyScope::Mine->label())->toBe('Só os meus atendimentos');
});

it('opens the profile page from the panel', function () {
    loginAsAttendant();

    $this->get('/admin/profile')->assertOk()->assertSee('Avisos');
});

it('saves the alert preferences', function () {
    $user = loginAsAttendant();

    Livewire::test(EditProfile::class)
        ->fillForm([
            'notify_scope' => NotifyScope::All->value,
            'sound_enabled' => false,
            'browser_notifications_enabled' => false,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $user->refresh();
    expect($user->notify_scope)->toBe(NotifyScope::All)
        ->and($user->sound_enabled)->toBeFalse()
        ->and($user->browser_notifications_enabled)->toBeFalse();
});

it('changes the password with the right current password', function () {
    $user = loginAsAttendant();

    Livewire::test(EditProfile::class)
        ->fillForm(['password' => 'nova-senha-123', 'passwordConfirmation' => 'nova-senha-123', 'currentPassword' => 'password'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Hash::check('nova-senha-123', $user->refresh()->password))->toBeTrue();
});

it('refuses a wrong current password', function () {
    $user = loginAsAttendant();

    Livewire::test(EditProfile::class)
        ->fillForm(['password' => 'nova-senha-123', 'passwordConfirmation' => 'nova-senha-123', 'currentPassword' => 'errada'])
        ->call('save')
        ->assertHasFormErrors(['currentPassword']);

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
});

it('does not let users change their own email', function () {
    $user = loginAsAttendant();
    $email = $user->email;

    Livewire::test(EditProfile::class)
        ->fillForm(['email' => 'outro@example.test'])
        ->call('save');

    expect($user->refresh()->email)->toBe($email);
});
