<?php

use App\Actions\Tenants\CreateTenant;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Subdomain;
use App\Support\TenantSettings;
use App\Support\TenantUrl;
use Illuminate\Database\Events\MigrationEnded;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Tests\Support\NeverDropsDatabase;
use Tests\Support\TestTenants;

/*
 * The command is only ever run here, never in the local environment. The tests that end with a company
 * create its database on purpose; it has the test prefix and is dropped at the end of each test.
 */

/**
 * Runs `tenants:create` and hands back the exit code and everything it wrote to the terminal.
 *
 * @return array{0: int, 1: string}
 */
function runTenantsCreate(string $subdomain = 'nova', string $email = 'primeira@example.com'): array
{
    $exitCode = Artisan::call('tenants:create', [
        'name' => 'Empresa Nova',
        'subdomain' => $subdomain,
        'admin_name' => 'Primeira Pessoa',
        'admin_email' => $email,
    ]);

    return [$exitCode, Artisan::output()];
}

/**
 * The value the command printed after the given label.
 */
function shownAfter(string $label, string $output): string
{
    expect(preg_match('/^'.preg_quote($label, '/').': (\S+)$/mu', $output, $found))->toBe(1);

    return $found[1];
}

function expectCompanyVocabulary(string $output): void
{
    expect(mb_strtolower($output))->not->toContain('tenant')->not->toContain('inquilino');
}

function expectNothingCreated(): void
{
    expect(Tenant::query()->pluck('id')->all())->toEqualCanonicalizing(TestTenants::ids())
        ->and(DB::table('domains')->count())->toBe(count(TestTenants::ids()))
        ->and(TestTenants::testDatabases())->toHaveCount(count(TestTenants::ids()));
}

test('tenants:create shows the address, the e-mail, the password and the API secret, and logs neither secret', function () {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $exception = $event->context['exception'] ?? null;

        $logged[] = $event->message.' '.json_encode($event->context).' '.($exception instanceof Throwable ? (string) $exception : '');
    });

    [$exitCode, $output] = runTenantsCreate();

    $tenant = Tenant::query()->findOrFail('nova');

    expect($exitCode)->toBe(0)
        ->and($tenant->isReady())->toBeTrue()
        ->and($output)->toContain('Empresa criada')
        ->and(shownAfter('Endereço', $output))->toBe(TenantUrl::base($tenant))
        ->and(shownAfter('E-mail', $output))->toBe('primeira@example.com');

    $password = shownAfter('Senha', $output);
    $secret = shownAfter('Segredo da API', $output);

    // What was shown is what works: the password of the only user and the secret of the company.
    expect(inTenant($tenant, fn (): int => User::query()->count()))->toBe(1)
        ->and(inTenant($tenant, fn (): bool => Hash::check($password, User::query()->firstOrFail()->password)))->toBeTrue()
        ->and(inTenant($tenant, fn (): ?string => TenantSettings::integrationSecret()))->toBe($secret);

    expectCompanyVocabulary($output);

    $logLines = implode("\n", $logged);

    expect($logLines)->not->toContain($password)->not->toContain($secret);
});

test('the first person opens the board, the Chat and Marketing → Público in the created company', function () {
    [$exitCode, $output] = runTenantsCreate();

    expect($exitCode)->toBe(0);

    $tenant = Tenant::query()->findOrFail('nova');

    tenancy()->initialize($tenant);

    expect(Auth::attempt(['email' => shownAfter('E-mail', $output), 'password' => shownAfter('Senha', $output)]))->toBeTrue();

    foreach (['/admin/atendimento', '/admin/chat', '/admin/marketing/publico'] as $path) {
        $this->get(tenantUrl($tenant, $path))->assertOk();
    }
});

test('tenants:create refuses a value, names the field and creates nothing', function (string $subdomain, string $email, string $field) {
    [$exitCode, $output] = runTenantsCreate($subdomain, $email);

    expect($exitCode)->not->toBe(0)
        ->and($output)->toContain("\"{$field}\"")
        ->and($output)->toContain('Nenhuma empresa foi criada.')
        ->and($output)->not->toContain('Senha:')
        ->and($output)->not->toContain('Segredo da API:');

    expectCompanyVocabulary($output);
    expectNothingCreated();
})->with([
    'invalid subdomain' => ['Nova_Empresa', 'primeira@example.com', CreateTenant::FIELD_SUBDOMAIN],
    'subdomain too short' => ['ab', 'primeira@example.com', CreateTenant::FIELD_SUBDOMAIN],
    'reserved www' => ['www', 'primeira@example.com', CreateTenant::FIELD_SUBDOMAIN],
    'reserved app' => ['app', 'primeira@example.com', CreateTenant::FIELD_SUBDOMAIN],
    'reserved admin' => ['admin', 'primeira@example.com', CreateTenant::FIELD_SUBDOMAIN],
    'reserved api' => ['api', 'primeira@example.com', CreateTenant::FIELD_SUBDOMAIN],
    'reserved suporte' => ['suporte', 'primeira@example.com', CreateTenant::FIELD_SUBDOMAIN],
    'reserved painel' => ['painel', 'primeira@example.com', CreateTenant::FIELD_SUBDOMAIN],
    'subdomain already used' => [TestTenants::PRINCIPAL, 'primeira@example.com', CreateTenant::FIELD_SUBDOMAIN],
    'invalid e-mail' => ['nova', 'primeira-arroba-example.com', CreateTenant::FIELD_ADMIN_EMAIL],
]);

test('the six reserved subdomains of the specification are the ones refused', function () {
    expect(Subdomain::reserved())->toEqualCanonicalizing(['www', 'app', 'admin', 'api', 'suporte', 'painel']);
});

test('tenants:create names the database that already exists and leaves it there', function () {
    $database = TestTenants::databaseName('legado');

    DB::statement('create database "'.$database.'"');

    [$exitCode, $output] = runTenantsCreate('legado');

    expect($exitCode)->not->toBe(0)
        ->and($output)->toContain($database)
        ->and($output)->toContain('Nenhuma empresa foi criada.')
        ->and(Tenant::query()->whereKey('legado')->exists())->toBeFalse()
        ->and(TestTenants::testDatabases())->toContain($database);

    expectCompanyVocabulary($output);
});

test('tenants:create tells the step that failed and the final state', function (?string $manager, string $state) {
    Exceptions::fake();
    Event::listen(MigrationEnded::class, fn () => throw new RuntimeException('forced failure: migrations'));

    if ($manager !== null) {
        config(['tenancy.database.managers.pgsql' => $manager]);
    }

    [$exitCode, $output] = runTenantsCreate();

    expect($exitCode)->not->toBe(0)
        ->and($output)->toContain('Passo que falhou: '.CreateTenant::STEP_MIGRATIONS)
        ->and($output)->toContain('Estado final da empresa: '.$state)
        ->and($output)->not->toContain('forced failure')
        ->and($output)->not->toContain('Senha:')
        ->and(Tenant::query()->ready()->whereKey('nova')->exists())->toBeFalse()
        ->and(Tenant::query()->whereKey('nova')->exists())->toBe($manager !== null);

    expectCompanyVocabulary($output);

    $this->get(tenantUrl(new Tenant(['id' => 'nova']), '/admin/login'))->assertNotFound();
})->with([
    'undone' => [null, 'desfeita'],
    'undoing failed' => [NeverDropsDatabase::class, 'não pronta'],
]);
