<?php

namespace App\Console\Commands;

use App\Actions\Tenants\RotateIntegrationSecret;
use App\Actions\Tenants\SetDisplayTimezone;
use App\Models\Tenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Changes the configurations of one company: a thin shell over the actions, which hold the rules.
 *
 * The two operations of one call are stored together or not at all: a refused timezone leaves the secret as
 * it was. The new API secret is shown here once and nowhere else: it is written to the terminal only, never
 * to the log.
 */
#[Signature('tenants:settings {subdomain : O subdomínio da empresa} {--new-secret : Gera um segredo novo da API; o antigo deixa de valer na hora} {--timezone= : O fuso de exibição da empresa (identificador IANA, como America/Manaus)}')]
#[Description('Muda as configurações de uma empresa: segredo novo da API e fuso de exibição')]
class TenantSettingsCommand extends Command
{
    public function handle(RotateIntegrationSecret $rotateIntegrationSecret, SetDisplayTimezone $setDisplayTimezone): int
    {
        $subdomain = (string) $this->argument('subdomain');
        $newSecret = (bool) $this->option('new-secret');
        $timezone = $this->option('timezone');
        $timezone = is_string($timezone) ? $timezone : null;

        if (! $newSecret && $timezone === null) {
            $this->error('Nada a fazer: informe --new-secret, --timezone=<fuso> ou os dois.');

            return self::FAILURE;
        }

        $tenant = Tenant::query()->ready()->find($subdomain);

        if (! $tenant instanceof Tenant) {
            $this->error("A empresa \"{$subdomain}\" não existe ou não está pronta.");
            $this->line('Nenhuma configuração foi alterada.');

            return self::FAILURE;
        }

        $previous = tenant();

        try {
            tenancy()->initialize($tenant);

            // Stored together or not at all: the timezone goes first, so a refused one leaves the secret alone.
            $changed = DB::transaction(fn (): array => [
                'timezone' => $timezone === null ? null : $setDisplayTimezone->handle($timezone),
                'secret' => $newSecret ? $rotateIntegrationSecret->handle() : null,
            ]);
        } catch (InvalidArgumentException $refusal) {
            $this->error($refusal->getMessage());
            $this->line('Nenhuma configuração foi alterada.');

            return self::FAILURE;
        } finally {
            // The package's own run() does not go back when the callback throws.
            $previous instanceof Tenant ? tenancy()->initialize($previous) : tenancy()->end();
        }

        $this->info("Configurações da empresa {$tenant->id} atualizadas.");

        if ($changed['timezone'] !== null) {
            $this->line('Fuso de exibição: '.$changed['timezone']);
        }

        if ($changed['secret'] !== null) {
            $this->line('Segredo da API: '.$changed['secret']);
            $this->warn('Guarde o segredo da API agora: ele não é mostrado de novo. O segredo antigo deixou de valer.');
        }

        return self::SUCCESS;
    }
}
