<?php

use App\Filament\Auth\Login;
use Tests\Support\TestTenants;

test('home redirects guests to the panel login', function () {
    $this->get('/')->assertRedirect('/admin');

    $this->followingRedirects()->get('/')->assertOk()->assertSeeLivewire(Login::class);
});

test('home redirects authenticated users to the panel', function () {
    loginAsAttendant();

    $this->get('/')->assertRedirect('/admin');
});

test('home redirects to the panel on the same host of the company', function () {
    $company = TestTenants::principal();

    $this->get(tenantUrl($company, '/'))->assertRedirect(tenantUrl($company, '/admin'));

    expect(tenant()?->getTenantKey())->toBe($company->id);
});

test('login page has no heading', function () {
    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('fi-logo', false)
        ->assertDontSee('fi-simple-header-heading', false);
});
