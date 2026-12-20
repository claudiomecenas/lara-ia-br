<?php

namespace App\Support;

use SensitiveParameter;

/**
 * What the creation of a company hands back, once: where it answers and how the first person gets in.
 * The password and the API secret exist in plain text only here; the database keeps a hash and an
 * encrypted value. Never log, cache nor store this object.
 */
final readonly class CreatedTenant
{
    public function __construct(
        public string $subdomain,
        public string $url,
        public string $adminEmail,
        #[SensitiveParameter] public string $password,
        #[SensitiveParameter] public string $integrationSecret,
    ) {}
}
