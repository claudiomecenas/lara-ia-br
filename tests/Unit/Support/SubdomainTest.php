<?php

use App\Support\Subdomain;
use Tests\TestCase;

uses(TestCase::class);

it('accepts a valid subdomain', function (string $subdomain) {
    expect(Subdomain::validate($subdomain))->toBeNull()
        ->and(Subdomain::isValid($subdomain))->toBeTrue();
})->with([
    'letters' => ['acme'],
    'three characters with a number' => ['a1b'],
    'hyphens and numbers' => ['minha-empresa-2'],
    'forty characters' => [str_repeat('a', 40)],
    'starting with a number' => ['2acme'],
]);

it('refuses a subdomain outside the rule, saying why in Portuguese', function (string $subdomain, string $reason) {
    expect(Subdomain::validate($subdomain))->toBe($reason)
        ->and(Subdomain::isValid($subdomain))->toBeFalse();
})->with([
    'two characters' => ['ab', 'O subdomínio precisa ter de 3 a 40 caracteres.'],
    'forty-one characters' => [str_repeat('a', 41), 'O subdomínio precisa ter de 3 a 40 caracteres.'],
    'empty' => ['', 'O subdomínio precisa ter de 3 a 40 caracteres.'],
    'leading hyphen' => ['-acme', 'O subdomínio não pode começar nem terminar com hífen.'],
    'trailing hyphen' => ['acme-', 'O subdomínio não pode começar nem terminar com hífen.'],
    'uppercase' => ['Acme', 'O subdomínio só pode ter letras minúsculas de a a z, números e hífen.'],
    'underscore' => ['ac_me', 'O subdomínio só pode ter letras minúsculas de a a z, números e hífen.'],
    'dot' => ['ac.me', 'O subdomínio só pode ter letras minúsculas de a a z, números e hífen.'],
    'accent' => ['açme', 'O subdomínio só pode ter letras minúsculas de a a z, números e hífen.'],
    'space' => ['ac me', 'O subdomínio só pode ter letras minúsculas de a a z, números e hífen.'],
    'trailing line break' => ["acme\n", 'O subdomínio só pode ter letras minúsculas de a a z, números e hífen.'],
]);

it('refuses each reserved subdomain', function (string $subdomain) {
    expect(Subdomain::validate($subdomain))
        ->toBe('O subdomínio "'.$subdomain.'" é reservado e não pode ser usado por uma empresa.');
})->with(['www', 'app', 'admin', 'api', 'suporte', 'painel']);

it('keeps the six reserved subdomains in the configuration', function () {
    expect(config('tenancy.reserved_subdomains'))
        ->toEqualCanonicalizing(['www', 'app', 'admin', 'api', 'suporte', 'painel'])
        ->and(Subdomain::reserved())->toBe(config('tenancy.reserved_subdomains'));
});

it('follows the reserved list of the configuration', function () {
    config(['tenancy.reserved_subdomains' => ['interno']]);

    expect(Subdomain::validate('interno'))->not->toBeNull()
        ->and(Subdomain::validate('www'))->toBeNull();
});

it('never calls the company by another word in a refusal', function (string $subdomain) {
    expect(mb_strtolower((string) Subdomain::validate($subdomain)))
        ->not->toContain('tenant')
        ->not->toContain('inquilino');
})->with(['ab', '-acme', 'Acme', 'www']);
