<?php

use App\Enums\UserRole;
use App\Models\Contact;
use App\Models\User;
use App\Services\Whatsapp\WhatsappCloudApi;
use App\Support\InitialContent;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeWhatsappCloudApi;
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
    ->use(RefreshDatabase::class)
    ->in('Feature');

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
 * Headers the n8n sends to the integrations API. Pair with config(['services.n8n.secret' => 'segredo-n8n']).
 *
 * @return array<string, string>
 */
function integrationHeaders(string $secret = 'segredo-n8n'): array
{
    return ['Accept' => 'application/json', 'X-Integration-Secret' => $secret];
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
 * A real contact marked as a LaraTransfer client. The mark columns are not fillable, so they are
 * written with forceFill.
 *
 * @param  array<string, mixed>  $attributes
 */
function clientContact(array $attributes = []): Contact
{
    $mark = [];
    foreach (['laratransfer_client_id', 'laratransfer_phone_pending_at', 'laratransfer_phone_issue'] as $column) {
        if (array_key_exists($column, $attributes)) {
            $mark[$column] = $attributes[$column];
            unset($attributes[$column]);
        }
    }

    $contact = Contact::factory()->create($attributes);
    $contact->forceFill(['laratransfer_client_id' => 7, ...$mark])->save();

    return $contact->fresh();
}
