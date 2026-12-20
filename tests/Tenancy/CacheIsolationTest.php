<?php

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Mail\AiFallbackAlertMail;
use App\Mail\RefusedWhatsappNumberMail;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Providers\TenancyServiceProvider;
use App\Services\Ai\AiFallbackAlerter;
use App\Services\Ai\AiFallbackIncident;
use App\Support\InitialContent;
use App\Support\RefusedWhatsappNumberAlerter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\PermissionRegistrar;
use Stancl\Tenancy\Bootstrappers\CacheTenancyBootstrapper;

/**
 * Creates, in the company, the two permissions of the test, a role named `equipe` holding only the given one
 * and a user with that role. The ids are the same in every company (each database starts empty): only the
 * name of the permission the role holds differs. Returns the id of the user.
 */
function arrangeTeamRole(Tenant $tenant, Permission $held): int
{
    return inTenant($tenant, function () use ($held): int {
        foreach ([Permission::TeachAi, Permission::ExportContacts] as $permission) {
            PermissionModel::query()->create(['name' => $permission->value, 'guard_name' => 'web']);
        }

        $role = Role::query()->create(['name' => 'equipe', 'guard_name' => 'web', 'label' => 'Equipe', 'level' => 10, 'is_system' => false]);
        $role->givePermissionTo($held->value);

        $user = User::factory()->create();
        $user->assignRole('equipe');

        return $user->id;
    });
}

/**
 * What the user of the started company may do, asked the way the policies ask.
 *
 * @return array{teach: bool, export: bool}
 */
function abilitiesOf(int $userId): array
{
    $user = User::query()->findOrFail($userId);

    return [
        'teach' => $user->can(Permission::TeachAi->value),
        'export' => $user->can(Permission::ExportContacts->value),
    ];
}

test('the cache follows the started company', function () {
    expect(config('tenancy.bootstrappers'))->toContain(CacheTenancyBootstrapper::class)
        ->and(config('cache.default'))->toBe('redis');
});

test('a key written in one company is read neither in the other nor outside of a company', function () {
    inTenant($this->a, function (): void {
        Cache::put('aviso', 'de-a', 600);
        cache()->forever('contador', 'sete');
    });

    $read = fn (): array => [Cache::get('aviso'), Cache::has('aviso'), cache('contador')];

    expect(inTenant($this->a, $read))->toBe(['de-a', true, 'sete'])
        ->and(inTenant($this->b, $read))->toBe([null, false, null])
        ->and(tenant())->toBeNull()
        ->and($read())->toBe([null, false, null]);
});

test('a key written outside of a company is not read inside one', function () {
    Cache::put('aviso', 'central', 600);

    expect(inTenant($this->a, fn (): mixed => Cache::get('aviso')))->toBeNull()
        ->and(inTenant($this->b, fn (): mixed => Cache::get('aviso')))->toBeNull()
        ->and(Cache::get('aviso'))->toBe('central');
});

test('each company keeps its own value under the same key, and add only refuses inside the same company', function () {
    expect(inTenant($this->a, fn (): bool => Cache::add('janela', 'de-a', 600)))->toBeTrue()
        ->and(inTenant($this->b, fn (): bool => Cache::add('janela', 'de-b', 600)))->toBeTrue()
        ->and(Cache::add('janela', 'central', 600))->toBeTrue()
        ->and(inTenant($this->a, fn (): bool => Cache::add('janela', 'de-novo', 600)))->toBeFalse()
        ->and(inTenant($this->a, fn (): mixed => Cache::get('janela')))->toBe('de-a')
        ->and(inTenant($this->b, fn (): mixed => Cache::get('janela')))->toBe('de-b')
        ->and(Cache::get('janela'))->toBe('central');
});

test('forgetting or flushing the cache of one company leaves the other and the central one alone', function () {
    foreach ([$this->a, $this->b] as $tenant) {
        inTenant($tenant, function () use ($tenant): void {
            Cache::put('um', $tenant->id, 600);
            Cache::put('dois', $tenant->id, 600);
        });
    }

    Cache::put('um', 'central', 600);

    inTenant($this->a, fn (): bool => Cache::forget('um'));

    expect(inTenant($this->a, fn (): mixed => Cache::get('um')))->toBeNull()
        ->and(inTenant($this->b, fn (): mixed => Cache::get('um')))->toBe($this->b->id);

    inTenant($this->a, fn (): bool => Cache::flush());

    expect(inTenant($this->a, fn (): mixed => Cache::get('dois')))->toBeNull()
        ->and(inTenant($this->b, fn (): array => [Cache::get('um'), Cache::get('dois')]))->toBe([$this->b->id, $this->b->id])
        ->and(Cache::get('um'))->toBe('central');
});

test('the permission cache has one key per company and the default one outside of a company', function () {
    $registrar = app(PermissionRegistrar::class);
    $default = config('permission.cache.key');

    $keyOfA = inTenant($this->a, fn (): string => $registrar->cacheKey);
    $keyOfB = inTenant($this->b, fn (): string => $registrar->cacheKey);

    expect($registrar->cacheKey)->toBe($default)
        ->and($keyOfA)->toBe(TenancyServiceProvider::permissionCacheKey($this->a->id))
        ->and($keyOfB)->toBe(TenancyServiceProvider::permissionCacheKey($this->b->id))
        ->and($keyOfA)->toEndWith('.'.$this->a->id)
        ->and(array_unique([$keyOfA, $keyOfB, $default]))->toHaveCount(3);
});

test('a role of the same name with other permissions answers for the started company right after the cache of the other one is warm', function () {
    $userOfA = arrangeTeamRole($this->a, Permission::TeachAi);
    $userOfB = arrangeTeamRole($this->b, Permission::ExportContacts);

    expect($userOfA)->toBe($userOfB);

    // Warms the permission cache in `a`: in memory and in Redis.
    expect(inTenant($this->a, fn (): array => abilitiesOf($userOfA)))->toBe(['teach' => true, 'export' => false]);

    expect(inTenant($this->b, fn (): array => abilitiesOf($userOfB)))->toBe(['teach' => false, 'export' => true])
        ->and(inTenant($this->a, fn (): array => abilitiesOf($userOfA)))->toBe(['teach' => true, 'export' => false]);
});

test('with the memory of the process gone, each company still reads its own permissions from the cache', function () {
    $userOfA = arrangeTeamRole($this->a, Permission::TeachAi);
    $userOfB = arrangeTeamRole($this->b, Permission::ExportContacts);

    inTenant($this->a, fn (): array => abilitiesOf($userOfA));
    inTenant($this->b, fn (): array => abilitiesOf($userOfB));

    // A new process (another worker, the next request) has nothing in memory: only what is in Redis.
    app(PermissionRegistrar::class)->clearPermissionsCollection();

    expect(inTenant($this->b, fn (): array => abilitiesOf($userOfB)))->toBe(['teach' => false, 'export' => true])
        ->and(inTenant($this->a, fn (): array => abilitiesOf($userOfA)))->toBe(['teach' => true, 'export' => false]);
});

test('changing a role in one company does not drop the permission cache of the other', function () {
    $userOfA = arrangeTeamRole($this->a, Permission::TeachAi);
    $userOfB = arrangeTeamRole($this->b, Permission::ExportContacts);

    inTenant($this->b, fn (): array => abilitiesOf($userOfB));

    $registrar = app(PermissionRegistrar::class);
    $keyOfB = inTenant($this->b, fn (): string => $registrar->cacheKey);

    inTenant($this->a, function () use ($userOfA): void {
        abilitiesOf($userOfA);
        Role::query()->where('name', 'equipe')->firstOrFail()->givePermissionTo(Permission::ExportContacts->value);
    });

    expect($registrar->getCacheRepository()->has($keyOfB))->toBeTrue()
        ->and(inTenant($this->a, fn (): array => abilitiesOf($userOfA)))->toBe(['teach' => true, 'export' => true])
        ->and(inTenant($this->b, fn (): array => abilitiesOf($userOfB)))->toBe(['teach' => false, 'export' => true]);
});

test('a company started for the first time after another one installs its own permissions and roles', function () {
    $installed = function (): array {
        loginAsAdministrator();

        return [PermissionModel::query()->count(), Role::query()->count()];
    };

    $inA = inTenant($this->a, $installed);

    auth()->forgetGuards();

    expect(inTenant($this->b, $installed))->toBe($inA)
        ->and($inA[0])->toBe(count(Permission::cases()));
});

/**
 * Gives the company one user with the level of Administrador, the one the alerts are e-mailed to, and returns
 * the address.
 */
function arrangeAlertRecipient(Tenant $tenant): string
{
    return inTenant($tenant, function () use ($tenant): string {
        app(InitialContent::class)->installPermissionsAndRoles();

        $administrator = User::factory()->create(['email' => "administrador@{$tenant->id}.example.com"]);
        $administrator->assignRole(UserRole::Administrator->value);

        return $administrator->email;
    });
}

test('an AI fallback alert already sent in one company does not hold the same alert of the other inside the window', function () {
    Mail::fake();
    Log::spy();
    config(['services.ai_fallback.alert_every_minutes' => 60]);

    $recipientOfA = arrangeAlertRecipient($this->a);
    $recipientOfB = arrangeAlertRecipient($this->b);

    $report = fn () => app(AiFallbackAlerter::class)->report(new AiFallbackIncident('pre-atendimento', 'provedor-um', 'timeout', 504, false, false));

    inTenant($this->a, $report);
    inTenant($this->a, $report);

    Mail::assertQueued(AiFallbackAlertMail::class, 1);
    Mail::assertQueued(AiFallbackAlertMail::class, fn (AiFallbackAlertMail $mail): bool => $mail->hasTo($recipientOfA));

    inTenant($this->b, $report);
    inTenant($this->b, $report);
    inTenant($this->a, $report);

    Mail::assertQueued(AiFallbackAlertMail::class, 2);
    Mail::assertQueued(AiFallbackAlertMail::class, fn (AiFallbackAlertMail $mail): bool => $mail->hasTo($recipientOfB) && ! $mail->hasTo($recipientOfA));
});

test('a refused number alert already sent in one company does not hold the same alert of the other inside the window', function () {
    Mail::fake();
    Log::spy();

    $recipientOfA = arrangeAlertRecipient($this->a);
    $recipientOfB = arrangeAlertRecipient($this->b);

    $report = fn () => app(RefusedWhatsappNumberAlerter::class)->report('100000000000009');

    inTenant($this->a, $report);
    inTenant($this->a, $report);

    Mail::assertQueued(RefusedWhatsappNumberMail::class, 1);
    Mail::assertQueued(RefusedWhatsappNumberMail::class, fn (RefusedWhatsappNumberMail $mail): bool => $mail->hasTo($recipientOfA));

    inTenant($this->b, $report);
    inTenant($this->b, $report);
    inTenant($this->a, $report);

    Mail::assertQueued(RefusedWhatsappNumberMail::class, 2);
    Mail::assertQueued(RefusedWhatsappNumberMail::class, fn (RefusedWhatsappNumberMail $mail): bool => $mail->hasTo($recipientOfB) && ! $mail->hasTo($recipientOfA));
});

test('the API limit stays at 300 a minute for each IP and is counted for each company', function () {
    $from = fn (string $ip, Tenant $tenant) => $this->withServerVariables(['REMOTE_ADDR' => $ip])
        ->getJson(tenantUrl($tenant, '/api/integrations/conversations/1'));

    // No company of the arrangement has an API secret: every request that passes the limiter answers 404.
    $first = $from('203.0.113.7', $this->a);

    $first->assertNotFound()->assertHeader('X-RateLimit-Limit', '300')->assertHeader('X-RateLimit-Remaining', '299');

    for ($request = 2; $request <= 300; $request++) {
        $last = $from('203.0.113.7', $this->a);
    }

    $last->assertNotFound()->assertHeader('X-RateLimit-Remaining', '0');

    $from('203.0.113.7', $this->a)->assertTooManyRequests();

    $from('203.0.113.7', $this->b)->assertNotFound()->assertHeader('X-RateLimit-Remaining', '299');
    $from('203.0.113.8', $this->a)->assertNotFound()->assertHeader('X-RateLimit-Remaining', '299');
    $from('203.0.113.7', $this->a)->assertTooManyRequests();
});

test('the key of the API limiter carries the company and the IP', function () {
    $limiter = RateLimiter::limiter('integrations');
    $request = Request::create('/api/integrations/ai-fallback', 'POST', server: ['REMOTE_ADDR' => '203.0.113.7']);

    $limitOfA = inTenant($this->a, fn () => $limiter($request));
    $limitOfB = inTenant($this->b, fn () => $limiter($request));

    expect($limitOfA->maxAttempts)->toBe(300)
        ->and($limitOfA->decaySeconds)->toBe(60)
        ->and($limitOfA->key)->toBe("integrations:{$this->a->id}:203.0.113.7")
        ->and($limitOfB->key)->toBe("integrations:{$this->b->id}:203.0.113.7");
});
