<?php

use App\Enums\UserRole;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Roles\Pages\ViewRole;
use App\Filament\Resources\Roles\RoleResource;
use App\Models\Role;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission as PermissionModel;

function roleNamed(string $name): Role
{
    return Role::findByName($name, 'web');
}

function emptyCustomRole(): Role
{
    return Role::query()->create(['name' => 'plantao', 'guard_name' => 'web', 'label' => 'Plantão', 'level' => 15, 'is_system' => false]);
}

it('hides roles from attendants', function () {
    loginAsAttendant();

    expect(RoleResource::canViewAny())->toBeFalse();

    Livewire::test(ListRoles::class)->assertForbidden();
});

it('lets a manager read roles but not change them', function () {
    loginAsManager();
    $role = roleNamed('atendente');

    Livewire::test(ListRoles::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$role])
        ->assertActionHidden('create')
        ->assertActionVisible(TestAction::make('view')->table($role))
        ->assertActionHidden(TestAction::make('edit')->table($role));

    Livewire::test(CreateRole::class)->assertForbidden();
    Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])->assertForbidden();
});

it('shows the role in read-only view', function () {
    loginAsManager();

    Livewire::test(ViewRole::class, ['record' => roleNamed('gerente')->getRouteKey()])
        ->assertOk()
        ->assertSee('Gerente')
        ->assertSee('Criar, editar e excluir usuários')
        ->assertDontSee('Criar, editar e excluir papéis');
});

it('creates a role with a slug key and permissions', function () {
    loginAsAdministrator();
    $delete = PermissionModel::findByName('excluir_registros', 'web');

    Livewire::test(CreateRole::class)
        ->fillForm(['label' => 'Supervisão de Turno', 'level' => 20, 'permissions' => [$delete->id]])
        ->call('create')
        ->assertHasNoFormErrors();

    $role = roleNamed('supervisao_de_turno');
    expect($role->label)->toBe('Supervisão de Turno')
        ->and($role->level)->toBe(20)
        ->and($role->is_system)->toBeFalse()
        ->and($role->guard_name)->toBe('web')
        ->and($role->hasPermissionTo('excluir_registros'))->toBeTrue()
        ->and($role->permissions()->count())->toBe(1);
});

it('rejects a duplicated label or key', function () {
    loginAsAdministrator();

    Livewire::test(CreateRole::class)
        ->fillForm(['label' => 'Gerente', 'level' => 20])
        ->call('create')
        ->assertHasFormErrors(['label']);

    Livewire::test(CreateRole::class)
        ->fillForm(['label' => 'Gerente!', 'level' => 20])
        ->call('create')
        ->assertHasFormErrors(['label']);

    expect(Role::query()->count())->toBe(4);
});

it('caps the level at the actor level', function () {
    loginAsAdministrator();

    Livewire::test(CreateRole::class)
        ->fillForm(['label' => 'Diretoria', 'level' => 40])
        ->call('create')
        ->assertHasFormErrors(['level']);

    loginAsSuperAdmin();

    Livewire::test(CreateRole::class)
        ->fillForm(['label' => 'Diretoria', 'level' => 40])
        ->call('create')
        ->assertHasNoFormErrors();
});

it('keeps name and level of a system role but lets permissions change', function () {
    loginAsAdministrator();
    $gerente = roleNamed('gerente');
    $manageRoles = PermissionModel::findByName('gerenciar_papeis', 'web');

    Livewire::test(EditRole::class, ['record' => $gerente->getRouteKey()])
        ->assertFormFieldDisabled('label')
        ->assertFormFieldDisabled('level')
        ->fillForm(['permissions' => [$manageRoles->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    $gerente->refresh();
    expect($gerente->name)->toBe('gerente')
        ->and($gerente->label)->toBe('Gerente')
        ->and($gerente->level)->toBe(20)
        ->and($gerente->permissions()->pluck('name')->all())->toBe(['gerenciar_papeis']);
});

it('blocks deleting a system role', function () {
    loginAsAdministrator();

    Livewire::test(EditRole::class, ['record' => roleNamed('gerente')->getRouteKey()])
        ->assertActionHidden('delete');

    loginAsSuperAdmin();

    Livewire::test(EditRole::class, ['record' => roleNamed('gerente')->getRouteKey()])
        ->callAction('delete')
        ->assertNotified('Papel de sistema');

    expect(Role::query()->where('name', 'gerente')->exists())->toBeTrue();
});

it('blocks deleting a role that has users', function () {
    loginAsAdministrator();
    $role = emptyCustomRole();
    User::factory()->create()->assignRole($role->name);

    Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
        ->callAction('delete')
        ->assertNotified('Papel em uso');

    expect(Role::query()->whereKey($role->id)->exists())->toBeTrue();
});

it('deletes an empty custom role', function () {
    loginAsAdministrator();
    $role = emptyCustomRole();

    Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
        ->callAction('delete');

    expect(Role::query()->whereKey($role->id)->exists())->toBeFalse();
});

it('lists roles ordered by level with their counts', function () {
    loginAsAdministrator();
    User::factory()->create()->assignRole(UserRole::Attendant->value);

    Livewire::test(ListRoles::class)
        ->assertCanSeeTableRecords(Role::query()->ordered()->get(), inOrder: true)
        ->assertSee('Super Admin');
});

it('saves an edited custom role', function () {
    loginAsAdministrator();
    $role = emptyCustomRole();

    Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
        ->fillForm(['label' => 'Plantão Noturno', 'level' => 18])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($role->refresh())->label->toBe('Plantão Noturno')->level->toBe(18)->name->toBe('plantao');
});

it('rejects a label that produces an empty key', function () {
    loginAsAdministrator();

    Livewire::test(CreateRole::class)
        ->fillForm(['label' => '!!!', 'level' => 10])
        ->call('create')
        ->assertHasFormErrors(['label']);

    expect(Role::query()->where('name', '')->exists())->toBeFalse();
});

it('skips roles above the actor level when bulk deleting', function () {
    loginAsAdministrator();
    $within = Role::query()->create(['name' => 'nivel_30', 'guard_name' => 'web', 'label' => 'Nível 30', 'level' => 30, 'is_system' => false]);
    $above = Role::query()->create(['name' => 'nivel_35', 'guard_name' => 'web', 'label' => 'Nível 35', 'level' => 35, 'is_system' => false]);

    Livewire::test(ListRoles::class)
        ->selectTableRecords([$within->id, $above->id])
        ->callAction(TestAction::make('delete')->table()->bulk());

    expect(Role::query()->whereKey($within->id)->exists())->toBeFalse()
        ->and(Role::query()->whereKey($above->id)->exists())->toBeTrue();
});
