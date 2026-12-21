<?php

namespace App\Actions\Platform;

use App\Actions\Tenants\CreateTenant;
use RuntimeException;

/**
 * Another creation of the same subdomain is still running: this one did not start and nothing was changed.
 * The message (in Portuguese) is shown to whoever asked.
 */
class CompanyCreationInProgress extends RuntimeException
{
    public const string MESSAGE = 'Criação em andamento para este subdomínio. Aguarde terminar antes de tentar de novo.';

    /**
     * The refused field, in Portuguese, named as in TenantCreationFailed.
     */
    public readonly string $field;

    public function __construct()
    {
        parent::__construct(self::MESSAGE);

        $this->field = CreateTenant::FIELD_SUBDOMAIN;
    }
}
