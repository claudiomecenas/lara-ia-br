<?php

namespace App\Console\Commands;

use App\Actions\Tenants\CreateTenant;
use App\Actions\Tenants\TenantCreationFailed;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Creates one company: a thin shell over the CreateTenant action, which holds every rule.
 *
 * The password of the first person and the API secret are shown here once and nowhere else: they are
 * written to the terminal only, never to the log.
 */
#[Signature('tenants:create {name : O nome da empresa} {subdomain : O subdomínio da empresa (letras minúsculas, números e hífen)} {admin_name : O nome da primeira pessoa} {admin_email : O e-mail da primeira pessoa}')]
#[Description('Cria uma empresa: banco, modelo padrão, configurações iniciais e a primeira pessoa (Super Admin)')]
class CreateTenantCommand extends Command
{
    public function handle(CreateTenant $createTenant): int
    {
        try {
            $created = $createTenant->handle(
                (string) $this->argument('name'),
                (string) $this->argument('subdomain'),
                (string) $this->argument('admin_name'),
                (string) $this->argument('admin_email'),
            );
        } catch (TenantCreationFailed $failure) {
            $this->error($failure->getMessage());

            if ($failure->isRefusal()) {
                $this->line('Nenhuma empresa foi criada.');
            } else {
                $this->line('Passo que falhou: '.$failure->step);
                $this->line('Estado final da empresa: '.$failure->state);
                $this->line('O motivo técnico está no log da aplicação.');
            }

            return self::FAILURE;
        }

        $this->info('Empresa criada e pronta.');
        $this->line('Endereço: '.$created->url);
        $this->line('E-mail: '.$created->adminEmail);
        $this->line('Senha: '.$created->password);
        $this->line('Segredo da API: '.$created->integrationSecret);
        $this->warn('Guarde a senha e o segredo da API agora: eles não são mostrados de novo.');

        return self::SUCCESS;
    }
}
