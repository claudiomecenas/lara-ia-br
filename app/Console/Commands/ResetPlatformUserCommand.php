<?php

namespace App\Console\Commands;

use App\Actions\Platform\PlatformActionNotAllowed;
use App\Actions\Platform\ResetPlatformUserPassword;
use App\Actions\Platform\ResetPlatformUserTwoFactor;
use App\Models\PlatformUser;
use App\Support\TenantUrl;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Lets a person of the platform back in: a thin shell over the two reset actions, which hold every rule.
 *
 * The new password is shown here once and nowhere else: it is written to the terminal only, never to the log.
 */
#[Signature('platform:user-reset {email : O e-mail da pessoa da plataforma} {--new-password : Gera uma senha nova e a mostra uma única vez} {--reset-2fa : Zera o segundo fator, configurado de novo no próximo acesso}')]
#[Description('Reabre o acesso de uma pessoa da plataforma: senha nova, segundo fator zerado ou os dois')]
class ResetPlatformUserCommand extends Command
{
    public function handle(ResetPlatformUserPassword $resetPassword, ResetPlatformUserTwoFactor $resetTwoFactor): int
    {
        if (! $this->option('new-password') && ! $this->option('reset-2fa')) {
            $this->error('Diga o que refazer: --new-password (senha nova), --reset-2fa (segundo fator) ou as duas opções.');

            return self::FAILURE;
        }

        $email = (string) $this->argument('email');

        try {
            // The password is written as soon as it exists: a failure of the second step must not lose it.
            if ($this->option('new-password')) {
                $this->line('Senha: '.$resetPassword->handle($email)->password);
                $this->warn('Guarde a senha agora: ela não é mostrada de novo. A senha antiga deixou de valer.');
            }

            if ($this->option('reset-2fa')) {
                $resetTwoFactor->handle($email);
                $this->line('Segundo fator zerado: o aplicativo autenticador é configurado de novo no próximo acesso.');
            }
        } catch (PlatformActionNotAllowed $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }

        $this->line('E-mail: '.PlatformUser::normalizeEmail($email));
        $this->line('Endereço: '.TenantUrl::central().'/plataforma');
        $this->line('As sessões abertas dessa pessoa foram encerradas.');

        return self::SUCCESS;
    }
}
