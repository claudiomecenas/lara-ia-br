<?php

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Filament\Resources\WhatsappNumbers\Pages\CreateWhatsappNumber;
use App\Filament\Resources\WhatsappNumbers\Pages\EditWhatsappNumber;
use App\Filament\Resources\WhatsappNumbers\Pages\ListWhatsappNumbers;
use App\Filament\Resources\WhatsappNumbers\WhatsappNumberResource;
use App\Models\Conversation;
use App\Models\Role;
use App\Models\WhatsappNumber;
use App\Support\InitialContent;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\get;

it('lets only who manages WhatsApp reach the numbers', function (UserRole $role, bool $allowed) {
    loginAs($role);
    $number = WhatsappNumber::factory()->create();

    $index = get(WhatsappNumberResource::getUrl());
    $edit = get(WhatsappNumberResource::getUrl('edit', ['record' => $number]));

    $allowed ? $index->assertOk() : $index->assertForbidden();
    $allowed ? $edit->assertOk() : $edit->assertForbidden();
    expect(WhatsappNumberResource::canAccess())->toBe($allowed);
})->with([
    [UserRole::Attendant, false],
    [UserRole::Manager, false],
    [UserRole::Administrator, true],
    [UserRole::SuperAdmin, true],
]);

it('lists the numbers with their phone, Meta id and conversations', function () {
    loginAsAdministrator();
    $number = WhatsappNumber::factory()->default()->create(['label' => 'Principal', 'phone' => '+5511999990100', 'phone_number_id' => '100000000000001']);
    Conversation::factory()->count(2)->create(['whatsapp_number_id' => $number->id]);

    Livewire::test(ListWhatsappNumbers::class)
        ->assertCanSeeTableRecords([$number])
        ->assertSee('Principal')
        ->assertSee('+55 (11) 99999-0100')
        ->assertSee('100000000000001')
        ->assertTableColumnStateSet('conversations_count', 2, $number);
});

it('registers a number with the phone in canonical form', function () {
    loginAsAdministrator();

    Livewire::test(CreateWhatsappNumber::class)
        ->fillForm(['label' => 'Principal', 'phone' => '(11) 99999-0100', 'phone_number_id' => '100000000000001', 'is_active' => true, 'is_default' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    $number = WhatsappNumber::query()->firstOrFail();

    expect($number->phone)->toBe('+5511999990100')
        ->and($number->is_default)->toBeTrue()
        ->and($number->phone_number_id)->toBe('100000000000001');
});

it('validates the phone, the Meta id and their uniqueness', function () {
    loginAsAdministrator();
    WhatsappNumber::factory()->create(['phone' => '+5511999990100', 'phone_number_id' => '100000000000001']);

    Livewire::test(CreateWhatsappNumber::class)
        ->fillForm(['label' => 'Outro', 'phone' => '123', 'phone_number_id' => 'abc', 'is_active' => true])
        ->call('create')
        ->assertHasFormErrors(['phone', 'phone_number_id']);

    Livewire::test(CreateWhatsappNumber::class)
        ->fillForm(['label' => 'Outro', 'phone' => '11 99999-0100', 'phone_number_id' => '100000000000001', 'is_active' => true])
        ->call('create')
        ->assertHasFormErrors(['phone', 'phone_number_id']);

    expect(WhatsappNumber::query()->count())->toBe(1);
});

it('keeps one default: marking another unmarks the first, and the default must be active', function () {
    loginAsAdministrator();
    $first = WhatsappNumber::factory()->default()->create();
    $second = WhatsappNumber::factory()->create();

    Livewire::test(EditWhatsappNumber::class, ['record' => $second->getRouteKey()])
        ->fillForm(['is_default' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($first->fresh()->is_default)->toBeFalse()
        ->and($second->fresh()->is_default)->toBeTrue();

    Livewire::test(EditWhatsappNumber::class, ['record' => $second->getRouteKey()])
        ->fillForm(['is_active' => false, 'is_default' => true])
        ->call('save')
        ->assertHasFormErrors(['is_default']);
});

it('blocks deleting a number in use and deletes a free one', function () {
    loginAsAdministrator();
    $used = WhatsappNumber::factory()->create();
    Conversation::factory()->closed()->create(['whatsapp_number_id' => $used->id]);
    $free = WhatsappNumber::factory()->create();

    Livewire::test(EditWhatsappNumber::class, ['record' => $used->getRouteKey()])
        ->callAction('delete')
        ->assertNotified('Número em uso');

    Livewire::test(ListWhatsappNumbers::class)
        ->selectTableRecords([$used->id])
        ->callAction(TestAction::make('delete')->table()->bulk())
        ->assertNotified('Número em uso');

    Livewire::test(EditWhatsappNumber::class, ['record' => $free->getRouteKey()])->callAction('delete');

    expect(WhatsappNumber::query()->pluck('id')->all())->toBe([$used->id]);
});

it('grants the WhatsApp permission to administrators, once', function () {
    $content = app(InitialContent::class);
    $content->installPermissionsAndRoles();
    Role::query()->where('name', UserRole::Administrator->value)->firstOrFail()->revokePermissionTo(Permission::ManageWhatsapp->value);

    $content->installWhatsappPermission();
    $content->installWhatsappPermission();

    $holds = fn (UserRole $case): bool => Role::query()->where('name', $case->value)->firstOrFail()->hasPermissionTo(Permission::ManageWhatsapp->value);

    expect($holds(UserRole::Administrator))->toBeTrue()
        ->and($holds(UserRole::Manager))->toBeFalse()
        ->and($holds(UserRole::Attendant))->toBeFalse()
        ->and(Permission::ManageWhatsapp->label())->toBe('Cadastrar números e modelos do WhatsApp');
});
