<?php

use App\Actions\Platform\CompanyCreationInProgress;
use App\Actions\Platform\CreateCompany;
use App\Actions\Tenants\CreateTenant;
use App\Actions\Tenants\TenantCreationFailed;
use App\Models\Tenant;
use App\Support\CreatedTenant;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeCreateTenant;
use Tests\Support\TestTenants;

function creationLock(string $subdomain = 'inventada'): Lock
{
    return Cache::lock('platform:create-company:'.$subdomain, 60);
}

/**
 * Whether the creation of the subdomain could start now, seen from the central context. Leaves the lock free.
 */
function creationIsFree(string $subdomain = 'inventada'): bool
{
    expect(tenant())->toBeNull();

    $lock = creationLock($subdomain);
    $free = (bool) $lock->get();

    if ($free) {
        $lock->release();
    }

    return $free;
}

function askForCompany(string $subdomain = 'inventada'): CreatedTenant
{
    return app(CreateCompany::class)->handle('Empresa Inventada', $subdomain, 'Bia Inventada', 'bia@example.com');
}

test('a creation still running refuses another of the same subdomain and erases nothing', function () {
    $fake = FakeCreateTenant::bind();

    // What a creation halfway looks like: the row not ready and the database already there.
    $halfway = Tenant::query()->create(['id' => 'inventada', 'name' => 'Empresa Inventada', 'ready_at' => null]);
    $halfway->database()->manager()->createDatabase($halfway);

    $running = creationLock();
    expect($running->get())->toBeTrue();

    try {
        askForCompany();
        $this->fail('The creation should have been refused.');
    } catch (CompanyCreationInProgress $refusal) {
        expect($refusal->field)->toBe(CreateTenant::FIELD_SUBDOMAIN)
            ->and($refusal->getMessage())->toBe(CompanyCreationInProgress::MESSAGE)
            ->and(mb_strtolower($refusal->getMessage()))->toContain('criação em andamento');
    }

    expect($fake->calls)->toBe([])
        ->and(Tenant::query()->whereKey('inventada')->whereNull('ready_at')->exists())->toBeTrue()
        ->and(DB::table('pg_database')->where('datname', TestTenants::databaseName('inventada'))->exists())->toBeTrue()
        // The refusal does not let go of the lock of whoever is creating.
        ->and(creationIsFree())->toBeFalse();

    $running->release();
    askForCompany();

    expect($fake->calls)->toBe([[
        'name' => 'Empresa Inventada',
        'subdomain' => 'inventada',
        'adminName' => 'Bia Inventada',
        'adminEmail' => 'bia@example.com',
    ]]);
});

test('the creation runs in the central context with the lock taken, and lets go of it at the end', function () {
    $during = [];

    FakeCreateTenant::bind(function () use (&$during): void {
        $during = ['tenant' => tenant(), 'free' => creationIsFree()];
    });

    $created = askForCompany();

    expect($during)->toBe(['tenant' => null, 'free' => false])
        ->and($created->password)->toBe(FakeCreateTenant::PASSWORD)
        ->and(creationIsFree())->toBeTrue();
});

test('a failed creation goes up unchanged and lets go of the lock', function () {
    $failure = TenantCreationFailed::atStep(CreateTenant::STEP_MIGRATIONS, TenantCreationFailed::STATE_UNDONE, new RuntimeException('forced failure'));

    FakeCreateTenant::bind(fn () => throw $failure);

    try {
        askForCompany();
        $this->fail('The creation should have failed.');
    } catch (TenantCreationFailed $caught) {
        expect($caught)->toBe($failure);
    }

    expect(creationIsFree())->toBeTrue();
});

test('a creation that breaks inside a company still ends in the central context with the lock free', function () {
    FakeCreateTenant::bind(function (): void {
        tenancy()->initialize($this->a);

        throw new RuntimeException('forced failure inside a company');
    });

    expect(fn () => askForCompany())->toThrow(RuntimeException::class, 'forced failure inside a company')
        ->and(tenant())->toBeNull()
        ->and(creationIsFree())->toBeTrue();
});

test('with a company started nothing is created and no lock is taken', function () {
    $fake = FakeCreateTenant::bind();

    tenancy()->initialize($this->a);

    expect(fn () => askForCompany())->toThrow(LogicException::class)
        ->and(tenant()?->getTenantKey())->toBe('a');

    tenancy()->end();

    expect($fake->calls)->toBe([])
        ->and(creationIsFree())->toBeTrue();
});

test('the creation of one subdomain does not hold another back', function () {
    $fake = FakeCreateTenant::bind();
    creationLock('inventada')->get();

    askForCompany('outra');

    expect(array_column($fake->calls, 'subdomain'))->toBe(['outra']);
});

test('the lock outlives any request that creates a company', function () {
    // A lock that expired halfway would let a second run drop the database of the first one.
    expect(CreateCompany::LOCK_SECONDS)->toBe(900);
});
