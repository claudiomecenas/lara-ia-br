<?php

use App\Actions\Whatsapp\EnsureWhatsappVerifyToken;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Enums\WhatsappAccountFailure;
use App\Filament\Pages\WhatsappSettings;
use App\Filament\Resources\WhatsappNumbers\WhatsappNumberResource;
use App\Models\Role;
use App\Models\User;
use App\Services\Whatsapp\MetaPhoneNumber;
use App\Services\Whatsapp\WhatsappAccountApi;
use App\Support\InitialContent;
use App\Support\TenantSettings;
use App\Support\TenantUrl;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Livewire\Livewire;
use Tests\Support\FakeWhatsappAccountApi;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/**
 * Logs in a person whose role the company created itself, with exactly the given permissions.
 *
 * @param  list<Permission>  $permissions
 */
function loginWithSettingsRole(int $level, array $permissions): User
{
    app(InitialContent::class)->installPermissionsAndRoles();

    $role = Role::query()->create(['name' => 'configuracao', 'guard_name' => 'web', 'label' => 'Configuração', 'level' => $level, 'is_system' => false]);
    $role->givePermissionTo(array_map(fn (Permission $permission): string => $permission->value, $permissions));

    $user = User::factory()->create();
    $user->assignRole($role->name);
    actingAs($user);

    return $user;
}

function saveSettingsCredentials(): void
{
    TenantSettings::setWhatsappBusinessAccountId('200000000000001');
    useWhatsappToken('tok-teste-123');
    useWhatsappAppSecret('seg-teste-456');
}

/**
 * Everything the browser receives from the component: its HTML and the state it carries.
 */
function settingsBrowserPayload(mixed $component): string
{
    return $component->html().json_encode($component->snapshot);
}

it('shows the Configurações group with WhatsApp to an administrator', function () {
    loginAsAdministrator();

    $group = collect(Filament::getNavigation())->first(fn (NavigationGroup $group): bool => $group->getLabel() === 'Configurações');

    expect($group)->not->toBeNull()
        ->and(collect($group->getItems())->map->getLabel()->all())->toContain('WhatsApp')
        ->and(WhatsappSettings::getSlug())->toBe('configuracoes/whatsapp');

    get(WhatsappSettings::getUrl())->assertOk()->assertSee('WhatsApp');
});

it('hides the group and refuses the page to managers and attendants, even managing WhatsApp', function (UserRole $role) {
    app(InitialContent::class)->installPermissionsAndRoles();
    Role::findByName($role->value)->givePermissionTo(Permission::ManageWhatsapp->value);
    loginAs($role);

    $groups = collect(Filament::getNavigation())->map(fn (NavigationGroup $group): ?string => $group->getLabel())->all();

    expect($groups)->not->toContain('Configurações')
        ->and(WhatsappSettings::canAccess())->toBeFalse();

    get(WhatsappSettings::getUrl())->assertForbidden();
})->with([
    'gerente' => [UserRole::Manager],
    'atendente' => [UserRole::Attendant],
]);

it('opens for the new permission without the one of numbers, which stays refused', function () {
    loginWithSettingsRole(15, [Permission::ConfigureWhatsapp]);

    get(WhatsappSettings::getUrl())->assertOk();
    get(WhatsappNumberResource::getUrl())->assertForbidden();
});

it('lets a role of level 15 with the permission save', function () {
    loginWithSettingsRole(15, [Permission::ConfigureWhatsapp]);

    Livewire::test(WhatsappSettings::class)
        ->fillForm(['business_account_id' => '200000000000001', 'token' => 'tok-teste-123', 'app_secret' => 'seg-teste-456'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(TenantSettings::whatsappBusinessAccountId())->toBe('200000000000001')
        ->and(TenantSettings::whatsappToken())->toBe('tok-teste-123')
        ->and(TenantSettings::whatsappAppSecret())->toBe('seg-teste-456');
});

it('refuses saving and a new code to whom lost the permission, changing nothing', function () {
    loginAsAdministrator();
    saveSettingsCredentials();
    $code = app(EnsureWhatsappVerifyToken::class)->handle();

    $saving = Livewire::test(WhatsappSettings::class)
        ->fillForm(['business_account_id' => '200000000000099', 'token' => 'tok-outro', 'app_secret' => 'seg-outro']);
    $rotating = Livewire::test(WhatsappSettings::class)->mountAction('rotateVerifyToken');

    loginAsManager();

    $saving->call('save')->assertForbidden();
    $rotating->callMountedAction()->assertForbidden();

    expect(TenantSettings::whatsappBusinessAccountId())->toBe('200000000000001')
        ->and(TenantSettings::whatsappToken())->toBe('tok-teste-123')
        ->and(TenantSettings::whatsappAppSecret())->toBe('seg-teste-456')
        ->and(TenantSettings::whatsappVerifyToken())->toBe($code);
});

it('never sends the token nor the secret to the browser and says they are filled in', function () {
    loginAsAdministrator();
    saveSettingsCredentials();

    $page = Livewire::test(WhatsappSettings::class)
        ->assertSet('data.business_account_id', '200000000000001')
        ->assertSet('data.token', '')
        ->assertSet('data.app_secret', '');

    $payload = settingsBrowserPayload($page);
    $response = get(WhatsappSettings::getUrl())->assertOk();

    expect($payload)->not->toContain('tok-teste-123')->not->toContain('seg-teste-456')
        ->and($response->getContent())->not->toContain('tok-teste-123')->not->toContain('seg-teste-456')
        ->and($page->html())->toContain('200000000000001')
        ->and(substr_count($page->html(), 'Preenchido'))->toBe(2)
        ->and($page->html())->not->toContain('Não preenchido');
});

it('says the token and the secret are not filled in when they are not', function () {
    loginAsAdministrator();

    $html = Livewire::test(WhatsappSettings::class)->html();

    expect(substr_count($html, 'Não preenchido'))->toBe(2);
});

it('keeps the token and the secret when saving only the account, and empties the fields again', function () {
    loginAsAdministrator();
    saveSettingsCredentials();

    $page = Livewire::test(WhatsappSettings::class)
        ->fillForm(['business_account_id' => '200000000000002'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSet('data.token', '')
        ->assertSet('data.app_secret', '');

    expect(TenantSettings::whatsappBusinessAccountId())->toBe('200000000000002')
        ->and(TenantSettings::whatsappToken())->toBe('tok-teste-123')
        ->and(TenantSettings::whatsappAppSecret())->toBe('seg-teste-456');

    $page->fillForm(['token' => 'tok-novo-789'])->call('save')->assertSet('data.token', '');

    expect(TenantSettings::whatsappToken())->toBe('tok-novo-789')
        ->and(settingsBrowserPayload($page))->not->toContain('tok-novo-789');
});

it('shows the refusal of the account in Portuguese without saving', function () {
    loginAsAdministrator();

    Livewire::test(WhatsappSettings::class)
        ->fillForm(['business_account_id' => 'conta-abc', 'token' => 'tok-teste-123'])
        ->call('save')
        ->assertNotified()
        ->assertSet('data.token', '');

    expect(TenantSettings::whatsappBusinessAccountId())->toBeNull()
        ->and(TenantSettings::whatsappToken())->toBeNull();
});

it('has no way to remove a credential', function () {
    loginAsAdministrator();
    saveSettingsCredentials();

    $page = Livewire::test(WhatsappSettings::class);

    expect(collect($page->instance()->getCachedHeaderActions())->map->getName()->all())
        ->each->not->toMatch('/remove|delete|clear|forget/i')
        ->and(strtolower($page->html()))->not->toContain('remover')->not->toContain('apagar');

    $page->fillForm(['business_account_id' => '200000000000001', 'token' => null, 'app_secret' => null])->call('save');

    expect(TenantSettings::whatsappToken())->toBe('tok-teste-123')
        ->and(TenantSettings::whatsappAppSecret())->toBe('seg-teste-456');
});

it('shows the webhook address of the company and its verification code, the same on every visit', function () {
    loginAsAdministrator();

    $first = Livewire::test(WhatsappSettings::class);
    $code = TenantSettings::whatsappVerifyToken();

    expect($code)->toHaveLength(EnsureWhatsappVerifyToken::LENGTH)
        ->and(route('webhooks.whatsapp'))->toStartWith(TenantUrl::base());

    $first->assertSet('data.webhook_url', route('webhooks.whatsapp'))
        ->assertSet('data.verify_token', $code)
        ->assertSee('Endereço do webhook')
        ->assertSee('Código de verificação');

    Livewire::test(WhatsappSettings::class)->assertSet('data.verify_token', $code);
});

it('generates a new code only after the confirmation, warning that the old one stops working', function () {
    loginAsAdministrator();

    $page = Livewire::test(WhatsappSettings::class);
    $old = TenantSettings::whatsappVerifyToken();

    $page->mountAction('rotateVerifyToken')
        ->assertActionMounted('rotateVerifyToken')
        ->assertMountedActionModalSee('deixa de valer na Meta');

    expect(TenantSettings::whatsappVerifyToken())->toBe($old);

    $page->callMountedAction();

    $new = TenantSettings::whatsappVerifyToken();

    expect($new)->not->toBe($old)->toHaveLength(EnsureWhatsappVerifyToken::LENGTH);
    $page->assertSet('data.verify_token', $new);
});

it('never calls the company a tenant', function () {
    loginAsAdministrator();

    $html = strtolower(Livewire::test(WhatsappSettings::class)->html(stripInitialData: true));
    $view = strtolower((string) file_get_contents(resource_path('views/filament/pages/whatsapp-settings.blade.php')));

    foreach ([$html, $view] as $text) {
        expect($text)->not->toContain('ten'.'ant')->not->toContain('inqui'.'lino');
    }
});

it('loads no script nor style sheet from another domain', function () {
    loginAsAdministrator();

    $html = (string) get(WhatsappSettings::getUrl())->assertOk()->getContent();
    $host = (string) preg_replace('#^https?://#', '', TenantUrl::base());

    preg_match_all('/<(?:script|link)\b[^>]*\b(?:src|href)="(https?:)?\/\/([^\/"]+)/i', $html, $matches);

    expect($matches[2])->each->toBe($host);
});

/**
 * Puts the fake in place of the account reads of Meta and returns it, to count the reads.
 */
function settingsAccountApi(FakeWhatsappAccountApi $fake): FakeWhatsappAccountApi
{
    app()->instance(WhatsappAccountApi::class, $fake);

    return $fake;
}

it('tests the connection and lists the numbers of the account on the page', function () {
    loginAsAdministrator();
    saveSettingsCredentials();
    $fake = settingsAccountApi(FakeWhatsappAccountApi::returning([
        new MetaPhoneNumber('100000000000001', '+55 11 99999-0001'),
        new MetaPhoneNumber('100000000000002', '+55 11 3333-0002'),
    ]));

    $page = Livewire::test(WhatsappSettings::class)
        ->callAction('testConnection')
        ->assertSet('connectionReport.successful', true)
        ->assertSee('O token de acesso vale e a conta do WhatsApp foi encontrada')
        ->assertSeeInOrder(['+55 (11) 99999-0001', '100000000000001', '+55 (11) 3333-0002', '100000000000002']);

    expect($fake->reads)->toBe(1)
        ->and(substr_count($page->html(stripInitialData: true), 'data-connection-number'))->toBe(2)
        ->and(settingsBrowserPayload($page))->not->toContain('tok-teste-123')->not->toContain('seg-teste-456');
});

it('shows the reason of each failure of Meta, without the token', function (WhatsappAccountFailure $reason) {
    loginAsAdministrator();
    saveSettingsCredentials();
    settingsAccountApi(FakeWhatsappAccountApi::failing($reason, 'Detalhe da Meta 123'));

    $page = Livewire::test(WhatsappSettings::class)
        ->callAction('testConnection')
        ->assertSet('connectionReport.successful', false)
        ->assertSee($reason->message())
        ->assertSee('Detalhe da Meta 123');

    expect(settingsBrowserPayload($page))->not->toContain('tok-teste-123')->not->toContain('seg-teste-456')
        ->and(substr_count($page->html(stripInitialData: true), 'data-connection-number'))->toBe(0);
})->with([
    'token recusado' => [WhatsappAccountFailure::InvalidToken],
    'conta não encontrada' => [WhatsappAccountFailure::AccountNotFound],
    'acesso negado' => [WhatsappAccountFailure::AccessDenied],
    'Meta inacessível' => [WhatsappAccountFailure::Unreachable],
]);

it('names the missing token without calling Meta', function () {
    loginAsAdministrator();
    TenantSettings::setWhatsappBusinessAccountId('200000000000001');
    $fake = settingsAccountApi(FakeWhatsappAccountApi::returning([new MetaPhoneNumber('100000000000001', '+55 11 99999-0001')]));

    Livewire::test(WhatsappSettings::class)
        ->callAction('testConnection')
        ->assertSet('connectionReport.successful', false)
        ->assertSee(WhatsappAccountApi::FIELD_TOKEN)
        ->assertDontSee('100000000000001');

    expect($fake->reads)->toBe(0);
});

it('refuses the connection test to whom lost the permission', function () {
    loginAsAdministrator();
    saveSettingsCredentials();
    $fake = settingsAccountApi(FakeWhatsappAccountApi::returning());

    $page = Livewire::test(WhatsappSettings::class);

    loginAsManager();

    $page->call('mountAction', 'testConnection')->assertForbidden();

    expect($fake->reads)->toBe(0);
});

it('never reaches Meta from the page itself', function () {
    $page = (string) file_get_contents(app_path('Filament/Pages/WhatsappSettings.php'));

    expect($page)->not->toContain('WhatsappCloudApi')
        ->and($page)->not->toMatch('/WhatsappAccountApi::class|WhatsappAccountApi \$|->phoneNumbers\(/');
});
