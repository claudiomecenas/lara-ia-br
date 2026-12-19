<?php

use App\Enums\UserRole;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\Role;
use App\Models\Stage;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsManager();
});

it('lists users with their roles', function () {
    $manager = User::factory()->create();
    $manager->assignRole('gerente');

    Livewire::test(ListUsers::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$manager])
        ->assertSee('Gerente');
});

it('creates a user with several roles', function () {
    loginAsAdministrator();
    $roleIds = Role::query()->whereIn('name', ['gerente', 'administrador'])->pluck('id')->all();

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Claudio CEO',
            'email' => 'ceo@exemplo.com',
            'password' => 'segredo123',
            'roles' => $roleIds,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $user = User::query()->where('email', 'ceo@exemplo.com')->firstOrFail();
    expect($user->hasAllRoles(['gerente', 'administrador']))->toBeTrue()
        ->and(Hash::check('segredo123', $user->password))->toBeTrue();
});

it('requires a password only when creating', function () {
    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'Sem Senha', 'email' => 'sem@exemplo.com', 'password' => null])
        ->call('create')
        ->assertHasFormErrors(['password' => 'required']);
});

it('keeps the password when editing without filling it', function () {
    $user = User::factory()->create();
    $originalHash = $user->password;

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['name' => 'Nome Novo', 'password' => null])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($user->refresh()->name)->toBe('Nome Novo')
        ->and($user->password)->toBe($originalHash);
});

it('rejects a duplicated email', function () {
    User::factory()->create(['email' => 'dup@exemplo.com']);

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'Outro', 'email' => 'dup@exemplo.com', 'password' => 'segredo123'])
        ->call('create')
        ->assertHasFormErrors(['email' => 'unique']);
});

it('does not let users delete themselves', function () {
    Livewire::test(EditUser::class, ['record' => $this->me->getRouteKey()])
        ->assertActionHidden('delete');

    expect(User::query()->whereKey($this->me->id)->exists())->toBeTrue();
});

it('does not let the super admin delete themselves either', function () {
    $super = loginAsSuperAdmin();

    Livewire::test(EditUser::class, ['record' => $super->getRouteKey()])
        ->callAction('delete')
        ->assertNotified('Você não pode excluir o próprio usuário');

    expect(User::query()->whereKey($super->id)->exists())->toBeTrue();
});

it('skips the actor when bulk deleting and warns about it', function () {
    $other = User::factory()->create();

    Livewire::test(ListUsers::class)
        ->selectTableRecords([$this->me->id, $other->id])
        ->callAction(TestAction::make('delete')->table()->bulk())
        ->assertNotified();

    expect(User::query()->whereKey($this->me->id)->exists())->toBeTrue()
        ->and(User::query()->whereKey($other->id)->exists())->toBeFalse();
});

it('does not let the super admin delete themselves in bulk', function () {
    $super = loginAsSuperAdmin();
    $other = User::factory()->create();

    Livewire::test(ListUsers::class)
        ->selectTableRecords([$super->id, $other->id])
        ->callAction(TestAction::make('delete')->table()->bulk())
        ->assertNotified('Você não pode excluir o próprio usuário');

    expect(User::query()->whereKey($super->id)->exists())->toBeTrue()
        ->and(User::query()->whereKey($other->id)->exists())->toBeTrue();
});

it('hides users from attendants', function () {
    loginAsAttendant();

    expect(UserResource::canViewAny())->toBeFalse();

    Livewire::test(ListUsers::class)->assertForbidden();
});

it('offers a manager only roles up to manager', function () {
    $expected = Role::query()->whereIn('name', ['atendente', 'gerente'])->orderBy('level')->pluck('id')->map(fn (int $id): string => (string) $id)->all();

    Livewire::test(CreateUser::class)
        ->assertFormFieldExists('roles', fn (CheckboxList $field): bool => array_map('strval', array_keys($field->getOptions())) === $expected);
});

it('rejects a role above the actor level even if sent directly', function () {
    $adminRoleId = Role::query()->where('name', 'administrador')->value('id');

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'Intruso', 'email' => 'intruso@exemplo.com', 'password' => 'segredo123', 'roles' => [$adminRoleId]])
        ->call('create')
        ->assertHasFormErrors(['roles']);

    expect(User::query()->where('email', 'intruso@exemplo.com')->exists())->toBeFalse();
});

it('forbids a manager to edit an administrator', function () {
    $admin = User::factory()->create();
    $admin->assignRole(UserRole::Administrator->value);

    Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])->assertForbidden();
});

it('hides the roles field when editing yourself', function () {
    Livewire::test(EditUser::class, ['record' => $this->me->getRouteKey()])
        ->assertFormFieldHidden('roles');

    $other = User::factory()->create();
    Livewire::test(EditUser::class, ['record' => $other->getRouteKey()])
        ->assertFormFieldVisible('roles');
});

it('shows role labels in the table', function () {
    $admin = User::factory()->create();
    $admin->assignRole(UserRole::Administrator->value);
    loginAsSuperAdmin();

    Livewire::test(ListUsers::class)
        ->assertCanSeeTableRecords([$admin])
        ->assertSee('Administrador')
        ->assertDontSee('administrador');
});

it('skips users above the actor level when bulk deleting', function () {
    $attendant = User::factory()->create();
    $attendant->assignRole(UserRole::Attendant->value);
    $admin = User::factory()->create();
    $admin->assignRole(UserRole::Administrator->value);

    Livewire::test(ListUsers::class)
        ->selectTableRecords([$attendant->id, $admin->id])
        ->callAction(TestAction::make('delete')->table()->bulk());

    expect(User::query()->whereKey($attendant->id)->exists())->toBeFalse()
        ->and(User::query()->whereKey($admin->id)->exists())->toBeTrue();
});

it('ignores roles sent while editing yourself', function () {
    $adminRoleId = Role::query()->where('name', 'administrador')->value('id');

    Livewire::test(EditUser::class, ['record' => $this->me->getRouteKey()])
        ->fillForm(['name' => 'Eu Mesmo', 'roles' => [$adminRoleId]])
        ->call('save');

    expect($this->me->refresh()->getRoleNames()->all())->toBe(['gerente'])
        ->and($this->me->name)->toBe('Eu Mesmo');
});

it('the user form saves the stages of the user', function () {
    $stage = Stage::factory()->create(['handled_by_ai' => false]);
    $user = User::factory()->create();

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['stages' => [$stage->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($user->refresh()->stageIds())->toBe([$stage->id]);
});

it('the stages field lists only active human stages', function () {
    $human = Stage::factory()->create(['handled_by_ai' => false, 'is_active' => true, 'name' => 'HUMANA']);
    $ai = Stage::factory()->create(['handled_by_ai' => true, 'is_active' => true, 'name' => 'IA']);
    $inactive = Stage::factory()->create(['handled_by_ai' => false, 'is_active' => false, 'name' => 'INATIVA']);
    $user = User::factory()->create();

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->assertFormFieldExists('stages', function (Select $field) use ($human, $ai, $inactive): bool {
            $options = $field->getOptions();

            return array_key_exists($human->id, $options)
                && ! array_key_exists($ai->id, $options)
                && ! array_key_exists($inactive->id, $options);
        });
});
