<?php

use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\TenantPolicy;
use Illuminate\Support\Facades\Gate;

test('only a person of the platform lists and creates companies', function (string $ability) {
    $policy = new TenantPolicy;

    expect($policy->{$ability}(new PlatformUser))->toBeTrue()
        ->and($policy->{$ability}(new User))->toBeFalse();
})->with(['viewAny', 'create']);

test('nobody opens, changes nor deletes a company', function (string $ability) {
    $policy = new TenantPolicy;

    expect($policy->{$ability}(new PlatformUser, new Tenant))->toBeFalse()
        ->and($policy->{$ability}(new User, new Tenant))->toBeFalse();
})->with(['view', 'update', 'delete', 'forceDelete', 'restore']);

test('only a person of the platform changes the cap of the AI of a company', function () {
    $policy = new TenantPolicy;

    expect($policy->updateAiCap(new PlatformUser, new Tenant))->toBeTrue()
        ->and($policy->updateAiCap(new User, new Tenant))->toBeFalse()
        ->and(Gate::forUser(loginAsSuperAdmin())->allows('updateAiCap', new Tenant))->toBeFalse();
});

test('nobody deletes companies in bulk', function () {
    $policy = new TenantPolicy;

    expect($policy->deleteAny(new PlatformUser))->toBeFalse()
        ->and($policy->deleteAny(new User))->toBeFalse();
});

test('the super admin of a company does not pass the gate of the companies', function () {
    $superAdmin = loginAsSuperAdmin();

    expect(Gate::forUser($superAdmin)->allows('viewAny', Tenant::class))->toBeFalse()
        ->and(Gate::forUser($superAdmin)->allows('create', Tenant::class))->toBeFalse()
        ->and(Gate::forUser($superAdmin)->allows('delete', new Tenant))->toBeFalse()
        ->and(Gate::forUser($superAdmin)->allows('viewAny', User::class))->toBeTrue();
});

test('the gate reaches this policy for a company', function () {
    expect(Gate::getPolicyFor(Tenant::class))->toBeInstanceOf(TenantPolicy::class)
        ->and(Gate::forUser(new PlatformUser)->allows('create', Tenant::class))->toBeTrue()
        ->and(Gate::forUser(new PlatformUser)->allows('delete', new Tenant))->toBeFalse();
});
