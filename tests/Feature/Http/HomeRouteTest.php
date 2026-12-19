<?php

use App\Filament\Auth\Login;

test('home redirects guests to the panel login', function () {
    $this->get('/')->assertRedirect('/admin');

    $this->followingRedirects()->get('/')->assertOk()->assertSeeLivewire(Login::class);
});

test('home redirects authenticated users to the panel', function () {
    loginAsAttendant();

    $this->get('/')->assertRedirect('/admin');
});

test('login page has no heading', function () {
    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('fi-logo', false)
        ->assertDontSee('fi-simple-header-heading', false);
});
