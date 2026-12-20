<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Database\Console\Migrations\MigrateCommand;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Stancl\Tenancy\Commands\Migrate;
use Stancl\Tenancy\Events\DatabaseMigrated;
use Stancl\Tenancy\Events\MigratingDatabase;
use Throwable;

/**
 * `tenants:migrate` of the application, in the place of the package's one: applies the company migrations to
 * the database of each ready company, one after the other.
 *
 * The package's command stops at the first company that fails. Here a company that fails is named in the
 * output and in the log, and the others still run; the exit code is different from 0 when any failed, so
 * a deploy notices. A company that is not ready has no finished database and is left out. `migrate` is not
 * touched: it applies only the central migrations.
 */
class MigrateTenants extends Migrate
{
    protected $description = 'Aplica as migrations de empresa em cada empresa pronta; a falha de uma empresa não para as outras';

    public function handle(): int
    {
        foreach (config('tenancy.migration_parameters') as $parameter => $value) {
            if (! $this->input->hasParameterOption($parameter)) {
                $this->input->setOption(ltrim($parameter, '-'), $value);
            }
        }

        if (! $this->confirmToProceed()) {
            return self::FAILURE;
        }

        /** @var list<string> $asked */
        $asked = array_values(array_filter((array) $this->option('tenants'), is_string(...)));

        $tenants = Tenant::query()
            ->ready()
            ->when($asked !== [], fn ($query) => $query->whereKey($asked))
            ->orderBy('id')
            ->get();

        $failed = array_values(array_diff($asked, $tenants->modelKeys()));

        foreach ($failed as $missing) {
            $this->error("A empresa {$missing} não existe ou não está pronta.");
        }

        $done = 0;

        foreach ($tenants as $tenant) {
            // The collection of the companies package is not typed by model.
            if (! $tenant instanceof Tenant) {
                continue;
            }

            $failure = $this->migrateInside($tenant);

            if ($failure === null) {
                $done++;

                continue;
            }

            $failed[] = $tenant->id;
            $this->error("Falhou na empresa {$tenant->id}: {$failure}");

            Log::error("Migrations: falha na empresa [{$tenant->id}]: {$failure}", ['empresa' => $tenant->id]);
        }

        $this->line("Empresas migradas: {$done}. Empresas com falha: ".count($failed).'.');

        if ($failed !== []) {
            $this->error('Com falha: '.implode(', ', $failed).'. Corrija e rode de novo: as empresas já migradas não são refeitas.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Applies the migrations inside the company and goes back to where the process was, even when it throws.
     *
     * @return string|null why it failed, in one line; null when it ended well
     */
    private function migrateInside(Tenant $tenant): ?string
    {
        $previous = tenant();

        try {
            tenancy()->initialize($tenant);

            $this->line("Empresa {$tenant->id}:");

            event(new MigratingDatabase($tenant));

            $exitCode = MigrateCommand::handle();

            if ($exitCode !== self::SUCCESS) {
                return "código de saída {$exitCode}";
            }

            event(new DatabaseMigrated($tenant));

            return null;
        } catch (Throwable $exception) {
            return Str::squish($exception::class.': '.$exception->getMessage());
        } finally {
            $this->leave($previous);
        }
    }

    /**
     * Never lets the company that just ran stay started: a failure while leaving it is reported and the
     * next company starts from its own initialization.
     */
    private function leave(mixed $previous): void
    {
        try {
            if ($previous instanceof Tenant) {
                tenancy()->initialize($previous);

                return;
            }

            tenancy()->end();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
