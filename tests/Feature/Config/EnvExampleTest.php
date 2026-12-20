<?php

/**
 * The `.env.example` is read as text, never loaded: what matters is what a fresh copy of it would hold.
 * Commented lines count too, so that a secret does not hide behind a `#`.
 *
 * @return array<string, string> the value of each key, without the quotes
 */
function envExample(bool $withCommented = false): array
{
    $values = [];

    foreach (preg_split('/\R/', (string) file_get_contents(base_path('.env.example'))) ?: [] as $line) {
        $pattern = $withCommented ? '/^(?:#\s*)?([A-Z][A-Z0-9_]*)=(.*)$/' : '/^([A-Z][A-Z0-9_]*)=(.*)$/';

        if (preg_match($pattern, trim($line), $match) === 1) {
            $values[$match[1]] = trim($match[2], '"\'');
        }
    }

    return $values;
}

function phpunitXml(): string
{
    return (string) file_get_contents(base_path('phpunit.xml'));
}

test('the env example points the central database at the PostgreSQL of Sail, with example values', function () {
    expect(envExample())
        ->toMatchArray([
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => 'pgsql',
            'DB_PORT' => '5432',
            'DB_DATABASE' => 'laravel',
            'DB_USERNAME' => 'sail',
            'DB_PASSWORD' => 'password',
        ]);
});

test('the env example brings the product domain, the platform secret with no value, the cache in Redis and an empty session domain', function () {
    expect(envExample())
        ->toMatchArray([
            'PRODUCT_DOMAIN' => 'localhost',
            'N8N_PLATFORM_SECRET' => '',
            'CACHE_STORE' => 'redis',
            'SESSION_DOMAIN' => '',
        ]);
});

test('the env example no longer brings the API secret nor the display timezone, not even commented', function () {
    $content = (string) file_get_contents(base_path('.env.example'));

    expect($content)
        ->not->toContain('N8N_INTEGRATION_SECRET')
        ->not->toContain('APP_DISPLAY_TIMEZONE');
});

test('no integration key of the env example has a value', function () {
    $values = envExample(withCommented: true);

    $integrationKeys = [
        'APP_KEY',
        'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY', 'AWS_BUCKET',
        'ANTHROPIC_API_KEY', 'OPENAI_API_KEY', 'GEMINI_API_KEY',
        'WHATSAPP_TOKEN',
        'N8N_PLATFORM_SECRET', 'N8N_SIMULATION_WEBHOOK_URL', 'N8N_API_KEY', 'N8N_WORKFLOW_ID', 'N8N_WORKFLOW_NAME',
        'REVERB_APP_ID', 'REVERB_APP_KEY', 'REVERB_APP_SECRET',
    ];

    foreach ($integrationKeys as $key) {
        expect($values)->toHaveKey($key)
            ->and($values[$key])->toBe('', "{$key} must have no value in .env.example");
    }

    // Whatever else looks like a secret is empty too. The three below are not secrets: the password of the
    // throwaway database of Sail and two placeholders of the framework.
    $examples = ['DB_PASSWORD' => 'password', 'REDIS_PASSWORD' => 'null', 'MAIL_PASSWORD' => 'null'];

    foreach ($values as $key => $value) {
        if (preg_match('/(KEY|KEY_ID|SECRET|TOKEN|PASSWORD)$/', $key) !== 1) {
            continue;
        }

        expect($value)->toBe($examples[$key] ?? '', "{$key} must have no value in .env.example");
    }
});

test('the env example has no real address of an n8n', function () {
    expect(envExample(withCommented: true)['N8N_API_URL'])->toBe('https://SEU-N8N/api/v1');
});

test('the suite keeps the cache in Redis, never in memory, and knows no API secret', function () {
    expect(phpunitXml())
        ->toContain('<env name="CACHE_STORE" value="redis"/>')
        ->not->toMatch('/name="CACHE_STORE"\s+value="array"/')
        ->not->toContain('N8N_INTEGRATION_SECRET')
        ->not->toContain('APP_DISPLAY_TIMEZONE');
});

test('the suite runs on the central database testing, with the test prefix and its own product domain', function () {
    expect(phpunitXml())
        // Forced, and written in the server variables too (the ones Laravel reads first): where DB_DATABASE is
        // already set in the environment (the CI job points it at the database `composer setup` migrates),
        // PHPUnit would otherwise keep that value and the suite would leave `testing`.
        ->toContain('<env name="DB_DATABASE" value="testing" force="true"/>')
        ->toContain('<server name="DB_DATABASE" value="testing"/>')
        ->toContain('<env name="TENANT_DB_PREFIX" value="teste_empresa_"/>')
        ->toContain('<env name="PRODUCT_DOMAIN" value="produto.test"/>')
        ->toContain('<directory>tests/Tenancy</directory>');
});
