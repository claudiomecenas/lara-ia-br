<?php

/**
 * The workflow is read as text: the suite needs Redis for the cache, so the job must start the
 * service, point the application at it and install the PHP extension of the client.
 */
function ciWorkflow(): string
{
    return (string) file_get_contents(base_path('.github/workflows/tests.yml'));
}

test('the ci workflow starts a redis service with a health check', function () {
    expect(ciWorkflow())
        ->toMatch('/^    services:\n(?:.*\n)*?      redis:\n\s+image: redis:alpine\n/m')
        ->toContain('- 6379:6379')
        ->toContain('--health-cmd "redis-cli ping"');
});

test('the ci job points the application at the redis service', function () {
    expect(ciWorkflow())
        ->toMatch('/^      REDIS_HOST: 127\.0\.0\.1$/m')
        ->toMatch('/^      REDIS_PORT: 6379$/m');
});

test('the ci job installs the redis extension', function () {
    expect(ciWorkflow())->toMatch('/^\s+extensions: .*\bredis\b/m');
});

test('the ci job still runs the setup and the checks, with pinned actions', function () {
    expect(ciWorkflow())
        ->toContain('run: composer setup')
        ->toContain('run: composer ci:check')
        ->toContain('actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1')
        ->toContain('shivammathur/setup-php@f3e473d116dcccaddc5834248c87452386958240')
        ->toContain('actions/setup-node@820762786026740c76f36085b0efc47a31fe5020');
});

test('the ci job creates the central test database before the setup, and the setup comes before the checks', function () {
    $workflow = ciWorkflow();

    $createTesting = strpos($workflow, "psql -h 127.0.0.1 -U sail -d laravel -c 'CREATE DATABASE testing'");
    $setup = strpos($workflow, 'run: composer setup');
    $checks = strpos($workflow, 'run: composer ci:check');

    expect($createTesting)->not->toBeFalse()
        ->and($setup)->toBeGreaterThan($createTesting)
        ->and($checks)->toBeGreaterThan($setup);
});

test('the ci application connects as the superuser of the PostgreSQL service, who can create the company databases', function () {
    expect(ciWorkflow())
        ->toMatch('/^      DB_CONNECTION: pgsql$/m')
        ->toMatch('/^      DB_USERNAME: sail$/m')
        ->toMatch('/^          POSTGRES_USER: sail$/m')
        ->toMatch('/^          POSTGRES_DB: laravel$/m')
        ->toMatch('/^      DB_DATABASE: laravel$/m');
});

test('composer setup migrates the central database only: it seeds nothing and creates no company', function () {
    /** @var array{scripts: array<string, list<string>>} $composer */
    $composer = json_decode((string) file_get_contents(base_path('composer.json')), true, flags: JSON_THROW_ON_ERROR);

    $setup = implode("\n", $composer['scripts']['setup']);

    expect($composer['scripts']['setup'])->toContain('@php artisan migrate --force')
        ->and($setup)->not->toContain('--seed')
        ->not->toContain('db:seed')
        ->not->toContain('tenants:')
        ->not->toContain('migrate:fresh')
        ->and($composer['scripts']['ci:check'])->toContain('@test');
});
