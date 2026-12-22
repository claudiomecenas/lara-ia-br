<?php

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Contact;
use App\Models\Role;
use App\Support\Ai\AiSettings;
use App\Support\InitialContent;

it('lets only who holds the permission export the contacts', function (UserRole $case, bool $allowed) {
    $user = loginAs($case);

    expect($user->can('exportContacts', Contact::class))->toBe($allowed);
})->with([
    [UserRole::Attendant, false],
    [UserRole::Manager, true],
    [UserRole::Administrator, true],
    [UserRole::SuperAdmin, true],
]);

it('grants the permission to export contacts to managers and administrators, once', function () {
    $content = app(InitialContent::class);
    $content->installPermissionsAndRoles();
    foreach ([UserRole::Manager, UserRole::Administrator] as $case) {
        Role::query()->where('name', $case->value)->firstOrFail()->revokePermissionTo(Permission::ExportContacts->value);
    }

    $content->installExportContactsPermission();
    $content->installExportContactsPermission();

    $holds = fn (string $name): bool => Role::query()->where('name', $name)->firstOrFail()->hasPermissionTo(Permission::ExportContacts->value);

    expect($holds(UserRole::Manager->value))->toBeTrue()
        ->and($holds(UserRole::Administrator->value))->toBeTrue()
        ->and($holds(UserRole::Attendant->value))->toBeFalse()
        ->and(Permission::ExportContacts->value)->toBe('exportar_contatos')
        ->and(Permission::ExportContacts->label())->toBe('Exportar a lista de e-mails dos contatos');
});

it('registers the Marketing group after Cadastros without changing the others', function () {
    loginAsSuperAdmin();

    $labels = collect(Filament\Facades\Filament::getNavigation())->map(fn ($group) => $group->getLabel())->values()->all();

    expect($labels)->toBe([null, AiSettings::name(), 'Cadastros', 'Marketing', 'Configurações']);
});
