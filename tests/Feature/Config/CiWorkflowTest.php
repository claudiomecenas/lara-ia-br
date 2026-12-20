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
