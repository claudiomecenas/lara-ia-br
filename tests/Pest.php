<?php

use App\Enums\UserRole;
use App\Filament\Platform\Auth\Login;
use App\Models\AiUsage;
use App\Models\Conversation;
use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WhatsappNumberOwner;
use App\Services\Whatsapp\WhatsappAccountApi;
use App\Services\Whatsapp\WhatsappCloudApi;
use App\Support\Ai\AiAccessKeys;
use App\Support\Ai\AiConfiguration;
use App\Support\InitialContent;
use App\Support\LocalTime;
use App\Support\TenantSettings;
use App\Support\TenantUrl;
use App\Support\WhatsappNumberRegistry;
use Filament\Facades\Filament;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FAQRCode\Google2FA;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeWhatsappAccountApi;
use Tests\Support\FakeWhatsappCloudApi;
use Tests\Support\HostBrowser;
use Tests\Support\InTestTenant;
use Tests\Support\TwoTenants;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(InTestTenant::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->use(TwoTenants::class)
    ->in('Tenancy');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every test file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Authenticate a fresh user holding the given system role against the admin panel.
 * Installs the permissions and system roles first (the content migration does not run in tests).
 * The user, the roles and the permissions are written in the started company: `principal` in `tests/Feature`.
 */
function loginAs(UserRole $role): User
{
    app(InitialContent::class)->installPermissionsAndRoles();

    $user = User::factory()->create();
    $user->assignRole($role->value);

    test()->actingAs($user);
    Filament::setCurrentPanel('admin');

    return $user;
}

function loginAsAttendant(): User
{
    return loginAs(UserRole::Attendant);
}

function loginAsManager(): User
{
    return loginAs(UserRole::Manager);
}

function loginAsAdministrator(): User
{
    return loginAs(UserRole::Administrator);
}

function loginAsSuperAdmin(): User
{
    return loginAs(UserRole::SuperAdmin);
}

/**
 * Runs the callback inside the given company and goes back to where the test was (no company, in
 * `tests/Tenancy`). Models read inside belong to the company connection: return plain values.
 *
 * @template TReturn
 *
 * @param  Closure(Tenant): TReturn  $callback
 * @return TReturn
 */
function inTenant(Tenant $tenant, Closure $callback): mixed
{
    return $tenant->run($callback);
}

/**
 * The absolute URL of a path on the host of the given company, built from the configuration.
 */
function tenantUrl(Tenant $tenant, string $path = '/'): string
{
    return TenantUrl::base($tenant).'/'.ltrim($path, '/');
}

/**
 * The absolute URL of a path on the central domain (the bare product domain), built from the configuration.
 */
function centralUrl(string $path = '/'): string
{
    return TenantUrl::central().'/'.ltrim($path, '/');
}

/**
 * The absolute URL of a path of the panel of the platform, on the central domain.
 */
function platformUrl(string $path = ''): string
{
    return centralUrl('/plataforma'.$path);
}

/**
 * Creates a person of the platform (central database), with the authenticator already set up unless told
 * otherwise. The password is the one of the factory: `password`.
 *
 * @param  array<string, mixed>  $attributes
 */
function platformPerson(bool $withTwoFactor = true, array $attributes = []): PlatformUser
{
    $factory = PlatformUser::factory();

    return ($withTwoFactor ? $factory->withAppAuthentication() : $factory)
        ->create(['name' => 'Ana Inventada', 'email' => 'ana@example.com', ...$attributes]);
}

/**
 * Authenticates the person against the panel of the platform, without going through the login form.
 */
function signInToPlatform(PlatformUser $person): void
{
    test()->actingAs($person, 'platform');
    Filament::setCurrentPanel('platform');
}

/**
 * Stores the API secret of the started company (`principal` in `tests/Feature`), the one `integrationHeaders()`
 * sends by default. In `tests/Tenancy`, call it inside `inTenant()`.
 */
function useIntegrationSecret(string $secret = 'segredo-n8n'): void
{
    TenantSettings::setIntegrationSecret($secret);
}

/**
 * Stores the WhatsApp access token of the started company (`principal` in `tests/Feature`), the one its sends
 * to Meta carry. Invented value. In `tests/Tenancy`, call it inside `inTenant()`.
 */
function useWhatsappToken(string $token = 'tok-teste-123'): void
{
    TenantSettings::setWhatsappToken($token);
}

/**
 * Puts the fake in place of the account reads of Meta and returns it, to count the reads.
 */
function useFakeAccountApi(FakeWhatsappAccountApi $fake): FakeWhatsappAccountApi
{
    app()->instance(WhatsappAccountApi::class, $fake);

    return $fake;
}

/**
 * Stores the WhatsApp token and account of the started company, so the account reads of Meta can be made.
 * Invented values. In `tests/Tenancy`, call it inside `inTenant()`.
 */
function storeWhatsappCredentials(): void
{
    useWhatsappToken('tok-teste-123');
    TenantSettings::setWhatsappBusinessAccountId('200000000000001');
}

/**
 * Stores the secret of the Meta application of the started company, the one that signs its webhooks.
 * Invented value. In `tests/Tenancy`, call it inside `inTenant()`.
 */
function useWhatsappAppSecret(string $appSecret = 'seg-teste-456'): void
{
    TenantSettings::setWhatsappAppSecret($appSecret);
}

/**
 * Stores the display timezone of the started company (`principal` in `tests/Feature`), the one every date on
 * screen follows. In `tests/Tenancy`, call it inside `inTenant()`.
 */
function useDisplayTimezone(string $timezone): void
{
    TenantSettings::setDisplayTimezone($timezone);
}

/**
 * Turns on the AI of the started company (`principal` in `tests/Feature`), straight in its settings: no
 * precondition is checked. In `tests/Tenancy`, call it inside `inTenant()`.
 */
function turnAiOn(): void
{
    TenantSettings::setAiEnabled(true);
}

/**
 * Turns off the AI of the started company, straight in its settings: no conversation is handed off.
 */
function turnAiOff(): void
{
    TenantSettings::setAiEnabled(false);
}

/**
 * Changes only the given fields of the configuration of the AI of the started company and returns the result.
 * The keys are the names of the properties of `AiConfiguration`. In `tests/Tenancy`, call it inside `inTenant()`.
 *
 * @param  array<string, mixed>  $overrides
 */
function useAiConfiguration(array $overrides): AiConfiguration
{
    $configuration = new AiConfiguration(...[...get_object_vars(TenantSettings::aiConfiguration()), ...$overrides]);

    TenantSettings::setAiConfiguration($configuration);

    if (array_key_exists('enabled', $overrides)) {
        TenantSettings::setAiEnabled($configuration->enabled);
    }

    return TenantSettings::aiConfiguration();
}

/**
 * Stores the monthly cap of AI messages of the company in the central database; null goes back to the default of
 * the platform. Straight in the column: no mark is reset and no threshold is looked at.
 */
function setAiCap(Tenant $tenant, ?int $cap): void
{
    Tenant::query()->findOrFail($tenant->id)->forceFill(['ai_monthly_cap' => $cap])->save();
}

/**
 * Stores how many AI messages the company used in its current month, straight in the central table: no threshold is
 * looked at.
 */
function setAiUsage(Tenant $tenant, int $messages): void
{
    $month = $tenant->run(fn (): string => LocalTime::now()->format('Y-m'));

    AiUsage::query()->updateOrCreate(['tenant_id' => $tenant->id, 'month' => $month], ['messages' => $messages]);
}

/**
 * The raw body of a Meta webhook (CT-02): each given `value` (the object `POST /api/integrations/whatsapp/inbound`
 * receives) becomes its own entry, with one change of the field `messages`, in the given order.
 *
 * @param  array<string, mixed>  ...$values
 */
function metaWebhookEnvelope(array ...$values): string
{
    return (string) json_encode([
        'object' => 'whatsapp_business_account',
        'entry' => array_map(fn (array $value): array => [
            'id' => '200000000000001',
            'changes' => [['field' => 'messages', 'value' => $value]],
        ], array_values($values)),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

/**
 * Posts the raw body to the webhook the way Meta does: as it is, with `X-Hub-Signature-256` made from the body and
 * the given application secret. No cookie, no session and no API secret go along.
 *
 * @return TestResponse<Response>
 */
function signedMetaPost(string $url, string $body, string $secret): TestResponse
{
    return test()->call('POST', $url, [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret),
    ], $body);
}

/**
 * Headers the n8n sends to the integrations API. Pair with useIntegrationSecret().
 *
 * @return array<string, string>
 */
function integrationHeaders(string $secret = 'segredo-n8n'): array
{
    return ['Accept' => 'application/json', 'X-Integration-Secret' => $secret];
}

/**
 * Issues an access key for the conversation in the started company, the one a call to the n8n would carry, and
 * returns it in plain text. In `tests/Tenancy`, call it inside `inTenant()`.
 */
function aiAccessKeyFor(Conversation $conversation): string
{
    return AiAccessKeys::issue($conversation->id);
}

/**
 * PNG bytes of a solid image, for media tests that need a real picture.
 */
function pngBytes(int $width, int $height, bool $transparent = false): string
{
    $image = imagecreatetruecolor($width, $height);

    if ($transparent) {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
    } else {
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 30, 100, 200));
    }

    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

/**
 * Binds a configured fake of the Meta Cloud API whose sends succeed. Nothing leaves the suite.
 */
function fakeWhatsapp(): FakeWhatsappCloudApi
{
    $fake = FakeWhatsappCloudApi::sending();
    app()->instance(WhatsappCloudApi::class, $fake);

    return $fake;
}

/**
 * Another company in the central database (only the row: no database is created) owning the given WhatsApp
 * number id at Meta, as if it had registered it.
 */
function centralNumberOwnedByAnotherCompany(string $phoneNumberId, string $companyId = 'vizinha'): Tenant
{
    $other = Tenant::query()->firstOrCreate(['id' => $companyId], ['name' => 'Vizinha Exemplo', 'ready_at' => now()]);

    WhatsappNumberOwner::query()->create(['phone_number_id' => $phoneNumberId, 'tenant_id' => $other->id]);

    return $other;
}

/**
 * The owner of each WhatsApp number id in the central table, by id.
 *
 * @return array<string, string>
 */
function centralNumberOwners(): array
{
    return WhatsappNumberOwner::query()->orderBy('phone_number_id')->pluck('tenant_id', 'phone_number_id')->all();
}

/**
 * Makes the next central statement starting with the given SQL fail, as a central database that broke.
 */
function failCentralStatement(string $startingWith): void
{
    WhatsappNumberRegistry::connection()->beforeExecuting(function (string $query) use ($startingWith): void {
        if (str_starts_with($query, $startingWith)) {
            throw new RuntimeException('Falha forçada no banco central.');
        }
    });
}

/**
 * Enters the panel of the platform through the login form, already open in the browser: e-mail and password, and
 * then the code of the authenticator. Returns the answer that signed the person in.
 *
 * @param  int  $ahead  how many codes ahead of the current one: a used code is refused the second time
 * @return TestResponse<Response>
 */
function enterPlatform(HostBrowser $browser, PlatformUser $person, string $password = 'password', int $ahead = 0): TestResponse
{
    $response = $browser->update(Login::class, ['data.email' => $person->email, 'data.password' => $password], 'authenticate');

    // The password alone signs nobody in.
    expect($response->assertOk()->json('components.0.effects.redirect'))->toBeNull();

    $response = $browser->update(Login::class, ['data.multiFactor.app.code' => platformCode($person, $ahead)], 'authenticate');

    expect($response->assertOk()->json('components.0.effects.redirect'))->toBe(platformUrl());

    return $response;
}

/**
 * The code the authenticator of the person shows now, or one of the next ones.
 */
function platformCode(PlatformUser $person, int $ahead = 0): string
{
    $google2fa = app(Google2FA::class);

    return $google2fa->oathTotp((string) $person->getAppAuthenticationSecret(), $google2fa->getTimestamp() + $ahead);
}
