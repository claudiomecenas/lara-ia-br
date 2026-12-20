<?php

use App\Actions\Tenants\RotateIntegrationSecret;
use App\Models\Conversation;
use App\Models\Tenant;
use App\Support\LocalTime;
use App\Support\TenantSettings;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/*
 * The command is only ever run here, never in the local environment: it writes in the companies `a` and `b`
 * of the suite, whose tables are emptied at the end of each test.
 */

/**
 * Runs `tenants:settings` and hands back the exit code and everything it wrote to the terminal.
 *
 * @param  array<string, mixed>  $options
 * @return array{0: int, 1: string}
 */
function runTenantsSettings(string $subdomain, array $options): array
{
    $exitCode = Artisan::call('tenants:settings', ['subdomain' => $subdomain, ...$options]);

    return [$exitCode, Artisan::output()];
}

/**
 * The `settings` rows of the company, as stored (the secret encrypted).
 *
 * @return array<string, string>
 */
function storedSettings(Tenant $tenant): array
{
    return inTenant($tenant, fn (): array => DB::table('settings')->orderBy('key')->pluck('value', 'key')->all());
}

function expectSettingsVocabulary(string $output): void
{
    expect(mb_strtolower($output))->not->toContain('tenant')->not->toContain('inquilino');
}

beforeEach(function () {
    foreach ([$this->a, $this->b] as $tenant) {
        inTenant($tenant, function () use ($tenant): void {
            TenantSettings::setIntegrationSecret('segredo-antigo-de-'.$tenant->id);
            TenantSettings::setDisplayTimezone('America/Recife');
        });
    }
});

test('--new-secret shows a new secret once, the old one answers 401 and the new one passes', function () {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->message.' '.json_encode($event->context);
    });

    $url = tenantUrl($this->a, '/api/integrations/conversations/'.inTenant($this->a, fn (): int => Conversation::factory()->create()->id));

    $this->getJson($url, integrationHeaders('segredo-antigo-de-a'))->assertOk();
    tenancy()->end();

    [$exitCode, $output] = runTenantsSettings('a', ['--new-secret' => true]);

    expect($exitCode)->toBe(0)
        ->and(tenant())->toBeNull()
        ->and(preg_match('/^Segredo da API: (\S+)$/mu', $output, $found))->toBe(1);

    $secret = $found[1];

    expect(strlen($secret))->toBe(RotateIntegrationSecret::SECRET_LENGTH)
        ->and(substr_count($output, $secret))->toBe(1)
        ->and($output)->not->toContain('segredo-antigo-de-a')
        ->and(inTenant($this->a, fn (): ?string => TenantSettings::integrationSecret()))->toBe($secret)
        ->and(storedSettings($this->a)[TenantSettings::INTEGRATION_SECRET])->not->toContain($secret)
        ->and(implode("\n", $logged))->not->toContain($secret);

    $this->getJson($url, integrationHeaders('segredo-antigo-de-a'))->assertUnauthorized();
    $this->getJson($url, integrationHeaders($secret))->assertOk();
    tenancy()->end();

    expect(inTenant($this->b, fn (): ?string => TenantSettings::integrationSecret()))->toBe('segredo-antigo-de-b')
        ->and(inTenant($this->a, fn (): string => TenantSettings::displayTimezone()))->toBe('America/Recife');

    expectSettingsVocabulary($output);
});

test('--timezone changes the timezone of the given company only', function () {
    [$exitCode, $output] = runTenantsSettings('a', ['--timezone' => 'America/Manaus']);

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('Fuso de exibição: America/Manaus')
        ->and($output)->not->toContain('Segredo da API')
        ->and(inTenant($this->a, fn (): string => LocalTime::timezone()))->toBe('America/Manaus')
        ->and(inTenant($this->b, fn (): string => LocalTime::timezone()))->toBe('America/Recife')
        ->and(inTenant($this->a, fn (): ?string => TenantSettings::integrationSecret()))->toBe('segredo-antigo-de-a');

    expectSettingsVocabulary($output);
});

test('the two operations run in one call', function () {
    [$exitCode, $output] = runTenantsSettings('b', ['--new-secret' => true, '--timezone' => 'America/Manaus']);

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('Fuso de exibição: America/Manaus')
        ->and(preg_match('/^Segredo da API: (\S+)$/mu', $output, $found))->toBe(1)
        ->and(inTenant($this->b, fn (): ?string => TenantSettings::integrationSecret()))->toBe($found[1])
        ->and(inTenant($this->b, fn (): string => TenantSettings::displayTimezone()))->toBe('America/Manaus')
        ->and(inTenant($this->a, fn (): ?string => TenantSettings::integrationSecret()))->toBe('segredo-antigo-de-a')
        ->and(inTenant($this->a, fn (): string => TenantSettings::displayTimezone()))->toBe('America/Recife');
});

test('a timezone that does not exist is refused and nothing changes', function (array $options) {
    $before = [storedSettings($this->a), storedSettings($this->b)];

    [$exitCode, $output] = runTenantsSettings('a', $options);

    expect($exitCode)->not->toBe(0)
        ->and($output)->toContain('Marte/Olympus')
        ->and($output)->toContain('Nenhuma configuração foi alterada.')
        ->and($output)->not->toContain('Segredo da API')
        ->and([storedSettings($this->a), storedSettings($this->b)])->toBe($before)
        ->and(inTenant($this->a, fn (): string => LocalTime::timezone()))->toBe('America/Recife')
        ->and(tenant())->toBeNull();

    expectSettingsVocabulary($output);
})->with([
    'alone' => [['--timezone' => 'Marte/Olympus']],
    'together with a new secret' => [['--timezone' => 'Marte/Olympus', '--new-secret' => true]],
]);

test('a subdomain of no ready company is refused and nothing changes', function (string $subdomain) {
    Tenant::query()->create(['id' => 'pendente', 'name' => 'Empresa pendente']);

    $before = [storedSettings($this->a), storedSettings($this->b)];

    [$exitCode, $output] = runTenantsSettings($subdomain, ['--new-secret' => true, '--timezone' => 'America/Manaus']);

    expect($exitCode)->not->toBe(0)
        ->and($output)->toContain("A empresa \"{$subdomain}\" não existe ou não está pronta.")
        ->and($output)->not->toContain('Segredo da API')
        ->and([storedSettings($this->a), storedSettings($this->b)])->toBe($before)
        ->and(tenant())->toBeNull();

    expectSettingsVocabulary($output);
})->with(['inexistente', 'pendente']);

test('without an operation the command refuses and nothing changes', function () {
    $before = storedSettings($this->a);

    [$exitCode, $output] = runTenantsSettings('a', []);

    expect($exitCode)->not->toBe(0)
        ->and($output)->toContain('Nada a fazer')
        ->and(storedSettings($this->a))->toBe($before);

    expectSettingsVocabulary($output);
});
