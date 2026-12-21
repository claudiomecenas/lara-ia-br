<?php

use App\Actions\Whatsapp\ListMetaPhoneNumbers;
use App\Actions\Whatsapp\RegisterWhatsappNumber;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Filament\Resources\WhatsappNumbers\Pages\CreateWhatsappNumber;
use App\Filament\Resources\WhatsappNumbers\Pages\EditWhatsappNumber;
use App\Filament\Resources\WhatsappNumbers\Pages\ListWhatsappNumbers;
use App\Filament\Resources\WhatsappNumbers\WhatsappNumberResource;
use App\Models\Conversation;
use App\Models\Role;
use App\Models\WhatsappNumber;
use App\Services\Whatsapp\MetaPhoneNumber;
use App\Support\InitialContent;
use App\Support\WhatsappNumberRegistry;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Tests\Support\FakeWhatsappAccountApi;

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

it('records the id of a number created by the form in the central table', function () {
    loginAsAdministrator();

    Livewire::test(CreateWhatsappNumber::class)
        ->fillForm(['label' => 'Principal', 'phone' => '(11) 99999-0100', 'phone_number_id' => '100000000000001', 'is_active' => true, 'is_default' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(WhatsappNumber::query()->count())->toBe(1)
        ->and(centralNumberOwners())->toBe(['100000000000001' => tenant()?->getTenantKey()]);
});

it('moves the central row when the form changes the id, and keeps it when it only deactivates', function () {
    loginAsAdministrator();
    $number = app(RegisterWhatsappNumber::class)->handle(['label' => 'Principal', 'phone' => '(11) 99999-0100', 'phone_number_id' => '100000000000001', 'is_active' => true]);

    Livewire::test(EditWhatsappNumber::class, ['record' => $number->getRouteKey()])
        ->fillForm(['phone_number_id' => '100000000000002'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($number->fresh()?->phone_number_id)->toBe('100000000000002')
        ->and(centralNumberOwners())->toBe(['100000000000002' => tenant()?->getTenantKey()]);

    Livewire::test(EditWhatsappNumber::class, ['record' => $number->getRouteKey()])
        ->fillForm(['is_active' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($number->fresh()?->is_active)->toBeFalse()
        ->and(centralNumberOwners())->toBe(['100000000000002' => tenant()?->getTenantKey()]);
});

it('frees the id when the number is deleted on its page or in bulk', function () {
    loginAsAdministrator();
    $register = fn (string $id, string $phone) => app(RegisterWhatsappNumber::class)->handle(['label' => 'Número '.$id, 'phone' => $phone, 'phone_number_id' => $id, 'is_active' => true]);
    $single = $register('100000000000001', '(11) 99999-0101');
    $first = $register('100000000000002', '(11) 99999-0102');
    $second = $register('100000000000003', '(11) 99999-0103');

    Livewire::test(EditWhatsappNumber::class, ['record' => $single->getRouteKey()])
        ->callAction('delete')
        ->assertNotNotified(WhatsappNumberResource::IN_USE_TITLE);

    expect(centralNumberOwners())->toBe(['100000000000002' => tenant()?->getTenantKey(), '100000000000003' => tenant()?->getTenantKey()]);

    Livewire::test(ListWhatsappNumbers::class)
        ->selectTableRecords([$first->id, $second->id])
        ->callAction(TestAction::make('delete')->table()->bulk());

    expect(WhatsappNumber::query()->count())->toBe(0)
        ->and(centralNumberOwners())->toBe([]);
});

it('keeps a number in use and its central row when deleted on its page or in bulk', function () {
    loginAsAdministrator();
    $used = app(RegisterWhatsappNumber::class)->handle(['label' => 'Principal', 'phone' => '(11) 99999-0100', 'phone_number_id' => '100000000000001', 'is_active' => true]);
    Conversation::factory()->closed()->create(['whatsapp_number_id' => $used->id]);

    Livewire::test(EditWhatsappNumber::class, ['record' => $used->getRouteKey()])
        ->callAction('delete')
        ->assertNotified(WhatsappNumberResource::IN_USE_TITLE);

    Livewire::test(ListWhatsappNumbers::class)
        ->selectTableRecords([$used->id])
        ->callAction(TestAction::make('delete')->table()->bulk())
        ->assertNotified(WhatsappNumberResource::IN_USE_TITLE);

    expect(WhatsappNumber::query()->count())->toBe(1)
        ->and(centralNumberOwners())->toBe(['100000000000001' => tenant()?->getTenantKey()]);
});

it('shows TAKEN on the form for an id of another company and creates nothing', function () {
    loginAsAdministrator();
    $other = centralNumberOwnedByAnotherCompany('100000000000001');

    Livewire::test(CreateWhatsappNumber::class)
        ->fillForm(['label' => 'Principal', 'phone' => '(11) 99999-0100', 'phone_number_id' => '100000000000001', 'is_active' => true])
        ->call('create')
        ->assertHasFormErrors(['phone_number_id'])
        ->assertSee(WhatsappNumberRegistry::TAKEN);

    $number = app(RegisterWhatsappNumber::class)->handle(['label' => 'Principal', 'phone' => '(11) 99999-0100', 'phone_number_id' => '100000000000002', 'is_active' => true]);

    Livewire::test(EditWhatsappNumber::class, ['record' => $number->getRouteKey()])
        ->fillForm(['phone_number_id' => '100000000000001'])
        ->call('save')
        ->assertHasFormErrors(['phone_number_id'])
        ->assertSee(WhatsappNumberRegistry::TAKEN);

    expect(WhatsappNumber::query()->pluck('phone_number_id')->all())->toBe(['100000000000002'])
        ->and(centralNumberOwners())->toBe(['100000000000001' => $other->id, '100000000000002' => tenant()?->getTenantKey()]);
});

it('refuses with TAKEN as a notification when another company takes the id between the validation and the write', function (string $page) {
    loginAsAdministrator();
    $number = $page === 'edit'
        ? app(RegisterWhatsappNumber::class)->handle(['label' => 'Principal', 'phone' => '(11) 99999-0100', 'phone_number_id' => '100000000000002', 'is_active' => true])
        : null;

    // Right after the form checks the central table, another company registers the same id.
    $raced = false;
    WhatsappNumberRegistry::connection()->listen(function ($query) use (&$raced): void {
        if (! $raced && str_starts_with($query->sql, 'select exists') && str_contains($query->sql, 'whatsapp_number_owners')) {
            $raced = true;
            centralNumberOwnedByAnotherCompany('100000000000001');
        }
    });

    $component = $number === null
        ? Livewire::test(CreateWhatsappNumber::class)
            ->fillForm(['label' => 'Principal', 'phone' => '(11) 99999-0100', 'phone_number_id' => '100000000000001', 'is_active' => true])
            ->call('create')
        : Livewire::test(EditWhatsappNumber::class, ['record' => $number->getRouteKey()])
            ->fillForm(['phone_number_id' => '100000000000001'])
            ->call('save');

    $component->assertHasNoFormErrors()
        ->assertNotified(WhatsappNumberResource::NOT_SAVED_TITLE);

    expect($raced)->toBeTrue()
        ->and(WhatsappNumber::query()->where('phone_number_id', '100000000000001')->exists())->toBeFalse()
        ->and(centralNumberOwners()['100000000000001'])->toBe('vizinha');
})->with(['create', 'edit']);

it('still saves a number registered before the central table even if another company claimed its id', function () {
    loginAsAdministrator();
    $number = WhatsappNumber::factory()->create(['phone_number_id' => '100000000000001', 'label' => 'Antigo']);
    centralNumberOwnedByAnotherCompany('100000000000001');

    Livewire::test(EditWhatsappNumber::class, ['record' => $number->getRouteKey()])
        ->fillForm(['label' => 'Principal'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($number->fresh()?->label)->toBe('Principal');
});

/**
 * Whether the checkbox of the given value is rendered disabled in the window of "Buscar da Meta".
 */
function metaCheckboxIsDisabled(string $html, string $value): bool
{
    preg_match('/<input[^>]*value="'.preg_quote($value, '/').'"[^>]*>/s', $html, $match);

    expect($match)->not->toBe([]);

    return str_contains($match[0], 'disabled');
}

it('offers "Buscar da Meta" beside "Criar" to who manages WhatsApp', function (UserRole $role) {
    loginAs($role);

    Livewire::test(ListWhatsappNumbers::class)
        ->assertActionVisible('fetchFromMeta')
        ->assertActionHasLabel('fetchFromMeta', 'Buscar da Meta')
        ->assertActionVisible('create');
})->with([UserRole::Administrator, UserRole::SuperAdmin]);

it('shows one line per number of Meta with its mark, the registered one not choosable', function () {
    loginAsAdministrator();
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::returning([
        new MetaPhoneNumber('100000000000001', '+55 11 99999-0001'),
        new MetaPhoneNumber('100000000000002', '+55 11 99999-0002'),
        new MetaPhoneNumber('100000000000003', '12'),
    ]));
    WhatsappNumber::factory()->create(['phone' => '+5511999990001', 'phone_number_id' => '100000000000001']);

    $component = Livewire::test(ListWhatsappNumbers::class)
        ->mountAction('fetchFromMeta')
        ->assertMountedActionModalSee(['+55 (11) 99999-0001', '+55 (11) 99999-0002', '100000000000003'])
        ->assertMountedActionModalSee([ListMetaPhoneNumbers::ALREADY_REGISTERED, ListMetaPhoneNumbers::UNKNOWN_PHONE]);

    $modal = $component->getMountedActionModalHtml();

    expect(metaCheckboxIsDisabled($modal, '100000000000001'))->toBeTrue()
        ->and(metaCheckboxIsDisabled($modal, '100000000000002'))->toBeFalse()
        ->and(metaCheckboxIsDisabled($modal, '100000000000003'))->toBeTrue();

    $component->setActionData(['phone_number_ids' => ['100000000000001']])
        ->callMountedAction()
        ->assertHasActionErrors(['phone_number_ids.0']);

    expect(WhatsappNumber::query()->count())->toBe(1);
});

it('registers the chosen number of Meta and only it', function () {
    loginAsAdministrator();
    storeWhatsappCredentials();
    $fake = useFakeAccountApi(FakeWhatsappAccountApi::returning([
        new MetaPhoneNumber('100000000000001', '+55 11 99999-0001'),
        new MetaPhoneNumber('100000000000002', '+55 11 99999-0002'),
    ]));

    Livewire::test(ListWhatsappNumbers::class)
        ->callAction('fetchFromMeta', data: ['phone_number_ids' => ['100000000000002']])
        ->assertHasNoActionErrors()
        ->assertNotified('1 número cadastrado');

    expect(WhatsappNumber::query()->pluck('phone_number_id')->all())->toBe(['100000000000002'])
        ->and(centralNumberOwners())->toBe(['100000000000002' => tenant()?->getTenantKey()])
        ->and($fake->reads)->toBe(2);
});

it('says what is missing without opening the list and without calling Meta', function () {
    loginAsAdministrator();
    $fake = useFakeAccountApi(FakeWhatsappAccountApi::returning([new MetaPhoneNumber('100000000000001', '+55 11 99999-0001')]));

    Livewire::test(ListWhatsappNumbers::class)
        ->mountAction('fetchFromMeta')
        ->assertActionNotMounted('fetchFromMeta')
        ->assertNotified(ListWhatsappNumbers::FETCH_FAILED_TITLE);

    expect($fake->reads)->toBe(0);
});

it('shows TAKEN when a chosen number of Meta belongs to another company', function () {
    loginAsAdministrator();
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::returning([new MetaPhoneNumber('100000000000001', '+55 11 99999-0001')]));
    centralNumberOwnedByAnotherCompany('100000000000001');

    Livewire::test(ListWhatsappNumbers::class)
        ->callAction('fetchFromMeta', data: ['phone_number_ids' => ['100000000000001']])
        ->assertNotified(WhatsappNumberResource::NOT_SAVED_TITLE);

    expect(WhatsappNumber::query()->count())->toBe(0);
});

it('warns that nothing was registered when the chosen number left the account at Meta', function () {
    loginAsAdministrator();
    storeWhatsappCredentials();
    useFakeAccountApi(FakeWhatsappAccountApi::returning([new MetaPhoneNumber('100000000000001', '+55 11 99999-0001')]));

    $component = Livewire::test(ListWhatsappNumbers::class)
        ->mountAction('fetchFromMeta')
        ->setActionData(['phone_number_ids' => ['100000000000001']]);

    useFakeAccountApi(FakeWhatsappAccountApi::returning([]));

    $component->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified(ListWhatsappNumbers::NOTHING_IMPORTED_TITLE);

    expect(WhatsappNumber::query()->count())->toBe(0);
});
