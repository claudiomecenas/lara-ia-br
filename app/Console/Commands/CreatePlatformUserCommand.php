<?php

namespace App\Console\Commands;

use App\Actions\Platform\CreatePlatformUser;
use App\Actions\Platform\PlatformActionNotAllowed;
use App\Support\TenantUrl;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Creates a person of the platform: a thin shell over the CreatePlatformUser action, which holds every rule.
 *
 * The password is shown here once and nowhere else: it is written to the terminal only, never to the log.
 */
#[Signature('platform:user {name : O nome da pessoa da plataforma} {email : O e-mail da pessoa da plataforma}')]
#[Description('Cria uma pessoa da plataforma, com acesso ao painel do domínio central, e mostra a senha uma única vez')]
class CreatePlatformUserCommand extends Command
{
    public function handle(CreatePlatformUser $createPlatformUser): int
    {
        try {
            $credentials = $createPlatformUser->handle(
                (string) $this->argument('name'),
                (string) $this->argument('email'),
            );
        } catch (PlatformActionNotAllowed $refusal) {
            $this->error($refusal->getMessage());
            $this->line('Nenhuma pessoa da plataforma foi criada.');

            return self::FAILURE;
        }

        $this->info('Pessoa da plataforma criada.');
        $this->line('Endereço: '.TenantUrl::central().'/plataforma');
        $this->line('E-mail: '.$credentials->email);
        $this->line('Senha: '.$credentials->password);
        $this->warn('Guarde a senha agora: ela não é mostrada de novo.');
        $this->line('O segundo fator (aplicativo autenticador) é configurado no primeiro acesso.');

        return self::SUCCESS;
    }
}
