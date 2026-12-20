<?php

namespace App\Console;

use Illuminate\Console\Command;

/**
 * Stands in the place of a command of the companies package that must never run here: it keeps the name,
 * takes whatever is typed after it and refuses, changing nothing. It lives outside of the commands folder
 * because it is not a command by itself: the provider builds one for each refused name.
 */
class RefusedTenantCommand extends Command
{
    public function __construct(string $name)
    {
        $this->signature = $name.' {arguments?*}';
        $this->description = 'Desligado neste sistema';

        parent::__construct();

        $this->setHidden(true);
        $this->ignoreValidationErrors();
    }

    public function handle(): int
    {
        $this->components->error(
            "O comando {$this->getName()} está desligado neste sistema e não alterou nada. "
            .'Para aplicar migrations em cada empresa use tenants:migrate; para rodar um comando em cada empresa use tenants:each.'
        );

        return self::FAILURE;
    }
}
