<?php

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\ClosingReason;
use App\Models\Role;
use App\Models\Stage;
use App\Models\User;
use App\Support\InitialContent;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission as PermissionModel;

function installInitialContent(): void
{
    app(InitialContent::class)->install();
}

it('does not run inside the test suite', function () {
    expect(Stage::query()->count())->toBe(0)
        ->and(Role::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe(0);
});

it('creates stages in order with colors and the AI flag', function () {
    installInitialContent();

    $stages = Stage::query()->ordered()->get();

    expect($stages->pluck('name')->all())->toBe(['SDR', 'ATENDIMENTO', 'FOLLOW UP', 'LOGISTICA', 'POS-VENDA'])
        ->and($stages->pluck('color')->all())->toBe(['#F59E0B', '#3B82F6', '#8B5CF6', '#EF4444', '#10B981'])
        ->and($stages->pluck('position')->all())->toBe([0, 1, 2, 3, 4])
        ->and($stages->pluck('handled_by_ai')->all())->toBe([true, false, false, false, false])
        ->and($stages->every(fn (Stage $stage): bool => $stage->is_active))->toBeTrue();
});

it('creates the closing reasons in order', function () {
    installInitialContent();

    expect(ClosingReason::query()->ordered()->pluck('name')->all())
        ->toBe(['Contratou', 'Sem resposta', 'Preço', 'Desrespeito', 'Fora da área', 'Duplicado', 'Outro'])
        ->and(ClosingReason::query()->active()->count())->toBe(7);
});

it('creates permissions and system roles with their permissions', function () {
    installInitialContent();

    expect(PermissionModel::query()->orderBy('name')->pluck('name')->all())
        ->toBe(['configurar_ia', 'configurar_whatsapp', 'ensinar_ia', 'excluir_registros', 'exportar_contatos', 'gerenciar_papeis', 'gerenciar_usuarios', 'gerenciar_whatsapp', 'unir_contatos', 'ver_papeis']);

    foreach (UserRole::cases() as $case) {
        $role = Role::findByName($case->value, 'web');
        expect($role)->toBeInstanceOf(Role::class)
            ->and($role->label)->toBe($case->label())
            ->and($role->level)->toBe($case->level())
            ->and($role->is_system)->toBeTrue()
            ->and($role->permissions->pluck('name')->sort()->values()->all())
            ->toBe(collect($case->permissions())->map(fn (Permission $p): string => $p->value)->sort()->values()->all());
    }
});

it('creates no user', function () {
    installInitialContent();

    expect(User::query()->count())->toBe(0)
        ->and(Stage::query()->count())->toBe(5)
        ->and(ClosingReason::query()->count())->toBe(7)
        ->and(PermissionModel::query()->count())->toBe(count(Permission::cases()))
        ->and(Role::query()->orderBy('name')->pluck('name')->all())
        ->toBe(collect(UserRole::cases())->map(fn (UserRole $role): string => $role->value)->sort()->values()->all());
});

it('is idempotent', function () {
    installInitialContent();
    $updatedAt = Stage::query()->orderBy('id')->pluck('updated_at', 'name')->all();

    $this->travelTo(now()->addMinutes(5));
    installInitialContent();

    expect(Stage::query()->count())->toBe(5)
        ->and(ClosingReason::query()->count())->toBe(7)
        ->and(Role::query()->count())->toBe(4)
        ->and(PermissionModel::query()->count())->toBe(10)
        ->and(User::query()->count())->toBe(0)
        ->and(Stage::query()->orderBy('id')->pluck('updated_at', 'name')->all())->toEqual($updatedAt);
});

it('completes a database that already has the old stages and roles', function () {
    foreach ([['SDR', '#F59E0B', 0, true], ['ATENDIMENTO', '#3B82F6', 1, false], ['LOGISTICA', '#8B5CF6', 2, false], ['POS-VENDA', '#10B981', 3, false]] as [$name, $color, $position, $ai]) {
        Stage::query()->create(['name' => $name, 'color' => $color, 'position' => $position, 'is_active' => true, 'handled_by_ai' => $ai]);
    }
    foreach (['atendente', 'gerente', 'administrador'] as $name) {
        Role::query()->create(['name' => $name, 'guard_name' => 'web', 'label' => '', 'level' => 10, 'is_system' => false]);
    }
    $existing = User::factory()->create(['email' => 'gerente@example.com', 'password' => 'outra-senha']);
    $existing->assignRole('gerente');

    installInitialContent();

    $byName = Stage::query()->get()->keyBy('name');
    expect($byName['FOLLOW UP']->position)->toBe(2)
        ->and($byName['LOGISTICA']->color)->toBe('#EF4444')
        ->and($byName['LOGISTICA']->position)->toBe(3)
        ->and($byName['POS-VENDA']->position)->toBe(4)
        ->and(Stage::query()->count())->toBe(5);

    $gerente = Role::findByName('gerente', 'web');
    expect($gerente->label)->toBe('Gerente')->and($gerente->level)->toBe(20)->and($gerente->is_system)->toBeTrue()
        ->and($gerente->hasPermissionTo('gerenciar_usuarios'))->toBeTrue()
        ->and(Role::findByName('super_admin', 'web')->level)->toBe(40);

    $existing->refresh();
    expect($existing->getRoleNames()->all())->toBe(['gerente'])
        ->and(Hash::check('outra-senha', $existing->password))->toBeTrue()
        ->and(User::query()->count())->toBe(1);
});

it('leaves a stage the owner recolored or moved alone', function () {
    Stage::query()->create(['name' => 'SDR', 'color' => '#000000', 'position' => 0, 'is_active' => true, 'handled_by_ai' => true]);
    Stage::query()->create(['name' => 'POS-VENDA', 'color' => '#10B981', 'position' => 9, 'is_active' => true, 'handled_by_ai' => false]);

    installInitialContent();

    $byName = Stage::query()->get()->keyBy('name');
    expect($byName['SDR']->color)->toBe('#000000')
        ->and($byName['POS-VENDA']->position)->toBe(9);
});

it('recreates a default stage that was renamed', function () {
    Stage::query()->create(['name' => 'Logística', 'color' => '#8B5CF6', 'position' => 2, 'is_active' => true, 'handled_by_ai' => false]);

    installInitialContent();

    $byName = Stage::query()->get()->keyBy('name');
    expect($byName['Logística']->color)->toBe('#8B5CF6')
        ->and($byName['LOGISTICA']->color)->toBe('#EF4444')
        ->and(Stage::query()->count())->toBe(6);
});

it('refreshes the permission cache', function () {
    Role::query()->create(['name' => 'gerente', 'guard_name' => 'web', 'label' => '', 'level' => 10, 'is_system' => false]);
    $user = User::factory()->create();
    $user->assignRole('gerente');
    expect($user->can('gerenciar_usuarios'))->toBeFalse();

    installInitialContent();

    expect($user->can('gerenciar_usuarios'))->toBeTrue();
});

it('gives no role to a user who has none', function () {
    $user = User::factory()->create();

    installInitialContent();

    expect($user->refresh()->getRoleNames()->all())->toBe([])
        ->and(User::query()->count())->toBe(1);
});

it('installs the disrespect closing reason once', function () {
    app(InitialContent::class)->installClosingReasons();
    $count = ClosingReason::query()->count();

    app(InitialContent::class)->installClosingReasons();

    expect(ClosingReason::query()->where('name', 'Desrespeito')->count())->toBe(1)
        ->and(ClosingReason::query()->count())->toBe($count);
});

it('marks ATENDIMENTO to receive the ai handoff on install', function () {
    installInitialContent();

    $stages = Stage::query()->ordered()->get();

    expect($stages->pluck('receives_ai_handoff')->all())->toBe([false, true, false, false, false])
        ->and($stages->where('receives_ai_handoff', true)->pluck('name')->all())->toBe(['ATENDIMENTO']);
});

it('leaves the stage the team chose to receive the ai handoff alone', function () {
    installInitialContent();

    Stage::query()->where('name', 'ATENDIMENTO')->first()?->update(['receives_ai_handoff' => false]);
    Stage::query()->where('name', 'FOLLOW UP')->first()?->update(['receives_ai_handoff' => true]);

    installInitialContent();
    app(InitialContent::class)->installAiHandoffStage();

    expect(Stage::query()->where('receives_ai_handoff', true)->pluck('name')->all())->toBe(['FOLLOW UP']);
});

it('marks the handoff stage on a database whose stages exist without the mark', function () {
    Stage::query()->create(['name' => 'SDR', 'color' => '#F59E0B', 'position' => 0, 'is_active' => true, 'handled_by_ai' => true]);
    Stage::query()->create(['name' => 'ATENDIMENTO', 'color' => '#3B82F6', 'position' => 1, 'is_active' => true, 'handled_by_ai' => false]);

    installInitialContent();

    expect(Stage::query()->where('receives_ai_handoff', true)->pluck('name')->all())->toBe(['ATENDIMENTO']);
});

it('installs the whole system content in one call', function () {
    installInitialContent();

    expect(User::query()->count())->toBe(0)
        ->and(Stage::query()->count())->toBe(5)
        ->and(Stage::query()->where('handled_by_ai', true)->pluck('name')->all())->toBe(['SDR'])
        ->and(Stage::query()->where('receives_ai_handoff', true)->pluck('name')->all())->toBe(['ATENDIMENTO'])
        ->and(ClosingReason::query()->count())->toBe(7)
        ->and(PermissionModel::query()->pluck('name')->sort()->values()->all())
        ->toBe(collect(Permission::cases())->map(fn (Permission $p): string => $p->value)->sort()->values()->all())
        ->and(Role::query()->where('is_system', true)->count())->toBe(count(UserRole::cases()));

    foreach (UserRole::cases() as $case) {
        expect(Role::findByName($case->value, 'web')->permissions()->count())->toBe(count($case->permissions()));
    }
});

it('gives the permissions to configure WhatsApp and the AI to Administrador and Super Admin only, keeping the eight older ones as they were', function () {
    installInitialContent();

    $holders = fn (string $permission): array => Role::query()
        ->whereHas('permissions', fn ($query) => $query->where('name', $permission))
        ->orderBy('level')
        ->pluck('name')
        ->all();

    expect(PermissionModel::query()->count())->toBe(10)
        ->and($holders('configurar_whatsapp'))->toBe(['administrador', 'super_admin'])
        ->and($holders('configurar_ia'))->toBe(['administrador', 'super_admin'])
        ->and($holders('excluir_registros'))->toBe(['gerente', 'administrador', 'super_admin'])
        ->and($holders('gerenciar_usuarios'))->toBe(['gerente', 'administrador', 'super_admin'])
        ->and($holders('ver_papeis'))->toBe(['gerente', 'administrador', 'super_admin'])
        ->and($holders('gerenciar_papeis'))->toBe(['administrador', 'super_admin'])
        ->and($holders('gerenciar_whatsapp'))->toBe(['administrador', 'super_admin'])
        ->and($holders('ensinar_ia'))->toBe(['gerente', 'administrador', 'super_admin'])
        ->and($holders('exportar_contatos'))->toBe(['gerente', 'administrador', 'super_admin'])
        ->and($holders('unir_contatos'))->toBe(['gerente', 'administrador', 'super_admin']);
});
