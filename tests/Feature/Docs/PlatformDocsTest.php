<?php

use App\Actions\Platform\CreateCompany;
use Illuminate\Support\Facades\Artisan;

/**
 * The owner's step by step of the platform (RF-40, CT-03, RNF-05): from the central migration to the first company
 * created on the screen, what production has to allow, and how to get back in.
 */
function platformDoc(string $path = 'docs/plataforma.md'): string
{
    $file = base_path($path);

    expect(is_file($file))->toBeTrue("The document [{$path}] is gone.");

    return (string) file_get_contents($file);
}

/**
 * The text under a heading of the second level, up to the next one.
 */
function platformDocSection(string $heading): string
{
    preg_match('/^## '.preg_quote($heading, '/').'\n(.*?)(?=^## |\z)/ms', platformDoc(), $section);

    expect($section)->toHaveKey(1);

    return $section[1];
}

it('brings the four steps of the owner in order', function () {
    $steps = platformDocSection('Passo a passo');

    preg_match_all('/^### (\d)\. /m', $steps, $numbers);

    expect($numbers[1])->toBe(['1', '2', '3', '4']);

    $position = -1;

    foreach (['artisan migrate', 'artisan platform:user "Nome" email@example.com', '{dominio-do-produto}/plataforma', '"Nova empresa"'] as $marker) {
        $found = strpos($steps, $marker);

        expect($found)->not->toBeFalse("The steps do not mention [{$marker}].")
            ->and($found)->toBeGreaterThan($position, "[{$marker}] is out of order.");

        $position = (int) $found;
    }

    expect($steps)->toContain('autenticador');
});

it('says what production has to allow for a creation inside the request', function () {
    expect(platformDocSection('Tempo máximo da requisição em produção'))
        ->toContain('max_execution_time')
        ->toContain('fastcgi_read_timeout')
        ->toContain('0,6 s')
        ->toContain((CreateCompany::LOCK_SECONDS / 60).' minutos');
});

it('says how to recover the access to a company whose delivery was lost', function () {
    expect(platformDocSection('Recuperar o acesso de uma empresa'))
        ->toContain('tenants:settings {subdomain} --new-secret')
        ->toContain('esqueci a senha');
});

it('says how a person of the platform gets back in, with each option and with both', function () {
    expect(platformDocSection('Recuperar o acesso da pessoa da plataforma'))
        ->toMatch('/platform:user-reset email@example\.com --new-password$/m')
        ->toMatch('/platform:user-reset email@example\.com --reset-2fa$/m')
        ->toMatch('/platform:user-reset email@example\.com --new-password --reset-2fa$/m')
        ->toContain('sessões');
});

it('names only commands and options that exist', function () {
    $commands = Artisan::all();

    expect($commands)->toHaveKeys(['platform:user', 'platform:user-reset', 'tenants:settings'])
        ->and($commands['platform:user-reset']->getDefinition()->hasOption('new-password'))->toBeTrue()
        ->and($commands['platform:user-reset']->getDefinition()->hasOption('reset-2fa'))->toBeTrue()
        ->and($commands['tenants:settings']->getDefinition()->hasOption('new-secret'))->toBeTrue();
});

it('has no real domain nor e-mail', function () {
    $document = platformDoc();

    preg_match_all('/[\w.+-]+@([\w-]+(?:\.[\w-]+)+)/u', $document, $emails);
    preg_match_all('#https?://([^\s/`)]+)#u', $document, $hosts);
    preg_match_all('/\b(?:[a-z0-9-]+\.)+(?:com|net|org|io|app|dev|br|ai|cloud)\b/i', $document, $domains);

    expect(array_values(array_unique($emails[1])))->toBe(['example.com'])
        ->and(array_values(array_diff($hosts[1], ['localhost', '{dominio-do-produto}'])))->toBe([])
        ->and(array_values(array_diff($domains[0], ['example.com'])))->toBe([]);
});

it('names the screen next to the command as the origin of the API secret in docs/api-n8n.md', function () {
    $lines = array_values(array_filter(
        explode("\n", platformDoc('docs/api-n8n.md')),
        fn (string $line): bool => str_starts_with($line, '| da API da empresa |'),
    ));

    expect($lines)->toHaveCount(1)
        ->and($lines[0])->toContain('"Nova empresa"')
        ->toContain('`tenants:create`');
});
