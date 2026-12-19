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
        ->toBe(['ensinar_ia', 'excluir_registros', 'exportar_contatos', 'gerenciar_papeis', 'gerenciar_usuarios', 'gerenciar_whatsapp', 'unir_contatos', 'ver_legado', 'ver_papeis']);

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

it('creates the five users with their roles and the default password', function () {
    installInitialContent();

    $roles = fn (string $email): array => User::query()->where('email', $email)->firstOrFail()->getRoleNames()->all();

    expect(User::query()->count())->toBe(5)
        ->and($roles('claudio@penseon.com.br'))->toBe(['super_admin'])
        ->and($roles('mecenas@seutransfer.com.br'))->toBe(['administrador'])
        ->and($roles('felipe@seutransfer.com.br'))->toBe(['gerente'])
        ->and($roles('aliah@seutransfer.com.br'))->toBe(['atendente'])
        ->and($roles('ingrid@seutransfer.com.br'))->toBe(['atendente'])
        ->and(User::query()->where('email', 'claudio@penseon.com.br')->firstOrFail()->name)->toBe('Cláudio Mecenas')
        ->and(User::query()->get()->every(fn (User $user): bool => Hash::check('password', $user->password)))->toBeTrue();
});

it('is idempotent', function () {
    installInitialContent();
    $updatedAt = User::query()->orderBy('id')->pluck('updated_at', 'email')->all();

    $this->travelTo(now()->addMinutes(5));
    installInitialContent();

    expect(Stage::query()->count())->toBe(5)
        ->and(ClosingReason::query()->count())->toBe(7)
        ->and(Role::query()->count())->toBe(4)
        ->and(PermissionModel::query()->count())->toBe(9)
        ->and(User::query()->count())->toBe(5)
        ->and(User::query()->orderBy('id')->pluck('updated_at', 'email')->all())->toEqual($updatedAt);
});

it('completes a database that already has the old stages and roles', function () {
    foreach ([['SDR', '#F59E0B', 0, true], ['ATENDIMENTO', '#3B82F6', 1, false], ['LOGISTICA', '#8B5CF6', 2, false], ['POS-VENDA', '#10B981', 3, false]] as [$name, $color, $position, $ai]) {
        Stage::query()->create(['name' => $name, 'color' => $color, 'position' => $position, 'is_active' => true, 'handled_by_ai' => $ai]);
    }
    foreach (['atendente', 'gerente', 'administrador'] as $name) {
        Role::query()->create(['name' => $name, 'guard_name' => 'web', 'label' => '', 'level' => 10, 'is_system' => false]);
    }
    $mecenas = User::factory()->create(['email' => 'mecenas@seutransfer.com.br', 'password' => 'outra-senha']);
    $mecenas->assignRole('gerente');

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

    $mecenas->refresh();
    expect($mecenas->getRoleNames()->all())->toBe(['gerente'])
        ->and(Hash::check('outra-senha', $mecenas->password))->toBeTrue()
        ->and(User::query()->where('email', 'claudio@penseon.com.br')->exists())->toBeTrue();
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

it('assigns the initial role only to a user who has none', function () {
    $felipe = User::factory()->create(['email' => 'felipe@seutransfer.com.br']);

    installInitialContent();

    expect($felipe->refresh()->getRoleNames()->all())->toBe(['gerente']);
});

it('installs the disrespect closing reason once', function () {
    app(InitialContent::class)->installClosingReasons();
    $count = ClosingReason::query()->count();

    app(InitialContent::class)->installClosingReasons();

    expect(ClosingReason::query()->where('name', 'Desrespeito')->count())->toBe(1)
        ->and(ClosingReason::query()->count())->toBe($count);
});

it('marks ATENDIMENTO to receive the ai handoff, and leaves an existing choice alone', function () {
    installInitialContent();

    app(InitialContent::class)->installAiHandoffStage();

    expect(Stage::query()->where('receives_ai_handoff', true)->pluck('name')->all())->toBe(['ATENDIMENTO']);

    Stage::query()->where('name', 'ATENDIMENTO')->first()?->update(['receives_ai_handoff' => false]);
    Stage::query()->where('name', 'FOLLOW UP')->first()?->update(['receives_ai_handoff' => true]);

    app(InitialContent::class)->installAiHandoffStage();

    expect(Stage::query()->where('receives_ai_handoff', true)->pluck('name')->all())->toBe(['FOLLOW UP']);
});
