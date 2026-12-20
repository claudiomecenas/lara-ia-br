<?php

namespace App\Actions\Tenants;

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use App\Support\CreatedTenant;
use App\Support\InitialContent;
use App\Support\Subdomain;
use App\Support\TenantSettings;
use App\Support\TenantUrl;
use Closure;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * Creates one company, step by step: the row and its domain, the database, the company schema, the default
 * content, the initial configurations and the first person, a Super Admin. Only then the company is marked
 * ready; until that moment it answers nowhere.
 *
 * A step that fails undoes what this run created (row, domain and database) and the failure says which step
 * it was. When the undoing itself fails the company stays not ready, and the next run with the same subdomain
 * finishes the cleaning and creates it again from nothing.
 *
 * This is the only application code that drops a database, and it only ever drops the one this run created
 * or the one of a company that is not ready. A database that was already there with no company is refused
 * and left untouched.
 */
class CreateTenant
{
    public const string STEP_VALIDATE = 'validar os dados';

    public const string STEP_CLEAN = 'limpar a empresa não pronta';

    public const string STEP_RECORD = 'criar o registro e o domínio';

    public const string STEP_DATABASE = 'criar o banco';

    public const string STEP_MIGRATIONS = 'aplicar as migrations';

    public const string STEP_CONTENT = 'instalar o modelo padrão';

    public const string STEP_SETTINGS = 'gravar as configurações iniciais';

    public const string STEP_FIRST_USER = 'criar a primeira pessoa';

    public const string STEP_READY = 'marcar a empresa como pronta';

    public const string FIELD_NAME = 'nome da empresa';

    public const string FIELD_SUBDOMAIN = 'subdomínio';

    public const string FIELD_ADMIN_NAME = 'nome da pessoa';

    public const string FIELD_ADMIN_EMAIL = 'e-mail';

    private const int PASSWORD_LENGTH = 24;

    private const int SECRET_LENGTH = 64;

    /**
     * @throws TenantCreationFailed when a value is refused, the database already exists or a step fails
     */
    public function handle(string $name, string $subdomain, string $adminName, string $adminEmail): CreatedTenant
    {
        $name = trim($name);
        $adminName = trim($adminName);
        $adminEmail = trim($adminEmail);

        $this->validate($name, $subdomain, $adminName, $adminEmail);

        $notReady = Tenant::query()->find($subdomain);

        $this->refuseExistingDatabase($subdomain, $notReady);

        if ($notReady !== null) {
            $this->cleanNotReady($notReady);
        }

        $password = Str::password(self::PASSWORD_LENGTH, symbols: false);
        $secret = Str::random(self::SECRET_LENGTH);

        $tenant = null;
        $databaseCreated = false;
        $step = self::STEP_RECORD;

        try {
            $tenant = $this->createRecord($name, $subdomain);

            $step = self::STEP_DATABASE;
            $this->ensureDatabaseIsAbsent($tenant);
            // From here on a database with this name can only be the one this run asked for, even when the
            // statement that creates it fails halfway.
            $databaseCreated = true;
            $tenant->database()->manager()->createDatabase($tenant);

            $step = self::STEP_MIGRATIONS;
            $this->inside($tenant, fn () => $this->migrate());

            $step = self::STEP_CONTENT;
            $this->inside($tenant, fn () => app(InitialContent::class)->install());

            $step = self::STEP_SETTINGS;
            $this->inside($tenant, function () use ($secret): void {
                TenantSettings::setIntegrationSecret($secret);
                TenantSettings::setDisplayTimezone(TenantSettings::DEFAULT_DISPLAY_TIMEZONE);
            });

            $step = self::STEP_FIRST_USER;
            $this->inside($tenant, fn () => $this->createFirstUser($adminName, $adminEmail, $password));

            $step = self::STEP_READY;
            $tenant->update(['ready_at' => now()]);
        } catch (Throwable $cause) {
            throw $this->undo($step, $tenant, $databaseCreated, $cause);
        }

        return new CreatedTenant(
            subdomain: $tenant->id,
            url: TenantUrl::base($tenant),
            adminEmail: $adminEmail,
            password: $password,
            integrationSecret: $secret,
        );
    }

    /**
     * Format and reserved names of the subdomain, the e-mail, the two names, and the subdomain of a company
     * that is already ready. The subdomain of a company that is not ready is not refused: it is recreated.
     *
     * @throws TenantCreationFailed
     */
    private function validate(string $name, string $subdomain, string $adminName, string $adminEmail): void
    {
        if ($name === '' || Str::length($name) > 255) {
            throw TenantCreationFailed::refused(self::FIELD_NAME, 'informe um nome de até 255 caracteres.');
        }

        $reason = Subdomain::validate($subdomain);

        if ($reason !== null) {
            throw TenantCreationFailed::refused(self::FIELD_SUBDOMAIN, $reason);
        }

        if ($adminName === '' || Str::length($adminName) > 255) {
            throw TenantCreationFailed::refused(self::FIELD_ADMIN_NAME, 'informe um nome de até 255 caracteres.');
        }

        if (Validator::make(['email' => $adminEmail], ['email' => ['required', 'email', 'max:255']])->fails()) {
            throw TenantCreationFailed::refused(self::FIELD_ADMIN_EMAIL, "\"{$adminEmail}\" não é um e-mail válido.");
        }

        if (Tenant::query()->ready()->whereKey($subdomain)->exists()) {
            throw TenantCreationFailed::refused(self::FIELD_SUBDOMAIN, "\"{$subdomain}\" já é usado por outra empresa.");
        }
    }

    /**
     * A database with the name this company would use, and no company to own it, was not created by us:
     * refuse before creating anything. The database of a company that is not ready is ours to clean.
     *
     * @throws TenantCreationFailed
     */
    private function refuseExistingDatabase(string $subdomain, ?Tenant $notReady): void
    {
        if ($notReady !== null) {
            return;
        }

        $candidate = new Tenant(['id' => $subdomain]);
        $database = (string) $candidate->database()->getName();

        if ($candidate->database()->manager()->databaseExists($database)) {
            throw TenantCreationFailed::existingDatabase($database);
        }
    }

    /**
     * Finishes removing what a failed creation left behind, so the company is created from nothing.
     *
     * @throws TenantCreationFailed when it cannot be cleaned; the company stays not ready
     */
    private function cleanNotReady(Tenant $notReady): void
    {
        try {
            $this->remove($notReady, dropDatabase: true);
        } catch (Throwable $cause) {
            report($cause);

            throw TenantCreationFailed::atStep(self::STEP_CLEAN, TenantCreationFailed::STATE_NOT_READY, $cause);
        }
    }

    /**
     * The row (not ready yet) and its domain, both or neither.
     */
    private function createRecord(string $name, string $subdomain): Tenant
    {
        return DB::connection($this->centralConnection())->transaction(function () use ($name, $subdomain): Tenant {
            $tenant = Tenant::query()->create(['id' => $subdomain, 'name' => $name, 'ready_at' => null]);
            $tenant->createDomain(TenantUrl::host($subdomain));

            return $tenant;
        });
    }

    /**
     * Checked again right before creating: a database that showed up meanwhile is not ours to drop.
     */
    private function ensureDatabaseIsAbsent(Tenant $tenant): void
    {
        $database = (string) $tenant->database()->getName();

        if ($tenant->database()->manager()->databaseExists($database)) {
            throw new RuntimeException("O banco \"{$database}\" já existe.");
        }
    }

    /**
     * Applies the company migrations to the database of the started company.
     */
    private function migrate(): void
    {
        $migrator = app(Migrator::class);

        /** @var list<string> $paths */
        $paths = Arr::wrap(config('tenancy.migration_parameters.--path'));

        $migrator->usingConnection('tenant', function () use ($migrator, $paths): void {
            if (! $migrator->repositoryExists()) {
                $migrator->getRepository()->createRepository();
            }

            $migrator->run($paths);
        });
    }

    /**
     * The first person of the started company. The password is stored only as a hash (cast of the model).
     */
    private function createFirstUser(string $name, string $email, #[SensitiveParameter] string $password): void
    {
        $user = User::query()->create(['name' => $name, 'email' => $email, 'password' => $password]);

        $user->assignRole(UserRole::SuperAdmin->value);
    }

    /**
     * Undoes what this run created and builds the failure to throw. The database is only dropped when this
     * run created it. When the undoing fails the company is left not ready.
     */
    private function undo(string $step, ?Tenant $tenant, bool $databaseCreated, Throwable $cause): TenantCreationFailed
    {
        report($cause);

        if ($tenant === null) {
            return TenantCreationFailed::atStep($step, TenantCreationFailed::STATE_UNDONE, $cause);
        }

        try {
            $this->remove($tenant, dropDatabase: $databaseCreated);
        } catch (Throwable $undoFailure) {
            report($undoFailure);

            $this->keepNotReady($tenant);

            return TenantCreationFailed::atStep($step, TenantCreationFailed::STATE_NOT_READY, $cause);
        }

        return TenantCreationFailed::atStep($step, TenantCreationFailed::STATE_UNDONE, $cause);
    }

    /**
     * Removes a company that is not ready: its database first (when asked, and when it exists), then the
     * domain and the row. The row goes last so that a database that could not be dropped still has an
     * owner, and the next run can clean it.
     */
    private function remove(Tenant $tenant, bool $dropDatabase): void
    {
        if ($tenant->isReady()) {
            $tenant->ready_at = null;
            $tenant->save();
        }

        if ($dropDatabase) {
            $manager = $tenant->database()->manager();

            if ($manager->databaseExists((string) $tenant->database()->getName())) {
                $manager->deleteDatabase($tenant);
            }
        }

        $tenant->domains()->delete();
        $tenant->delete();
    }

    /**
     * Whatever happened to the undoing, a company left behind never counts as ready.
     */
    private function keepNotReady(Tenant $tenant): void
    {
        try {
            Tenant::query()->whereKey($tenant->id)->whereNotNull('ready_at')->update(['ready_at' => null]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Runs the callback inside the company and always goes back to where the process was, so no connection
     * to the company database is left open when it has to be dropped.
     *
     * @param  Closure(): mixed  $callback
     */
    private function inside(Tenant $tenant, Closure $callback): void
    {
        $previous = tenant();

        try {
            tenancy()->initialize($tenant);

            $callback();
        } finally {
            if ($previous instanceof Tenant) {
                tenancy()->initialize($previous);
            } else {
                tenancy()->end();
            }
        }
    }

    private function centralConnection(): string
    {
        return (string) config('tenancy.database.central_connection');
    }
}
