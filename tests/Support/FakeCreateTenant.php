<?php

namespace Tests\Support;

use App\Actions\Tenants\CreateTenant;
use App\Support\CreatedTenant;
use Closure;

/**
 * Stands in for the creation of a company: no database is created. It keeps what it was asked for and answers
 * with an invented delivery, or with whatever the given behavior returns or throws.
 */
class FakeCreateTenant extends CreateTenant
{
    public const string PASSWORD = 'SenhaInventadaDaEntrega1';

    public const string SECRET = 'segredo-inventado-da-api-desta-entrega';

    /**
     * @var list<array{name: string, subdomain: string, adminName: string, adminEmail: string}>
     */
    public array $calls = [];

    /**
     * @param  (Closure(string): mixed)|null  $behavior  runs on each call with the subdomain, before the answer
     */
    public function __construct(private readonly ?Closure $behavior = null) {}

    /**
     * Puts the fake in the container and returns it, to look at the calls.
     *
     * @param  (Closure(string): mixed)|null  $behavior
     */
    public static function bind(?Closure $behavior = null): self
    {
        $fake = new self($behavior);
        app()->instance(CreateTenant::class, $fake);

        return $fake;
    }

    public function handle(string $name, string $subdomain, string $adminName, string $adminEmail): CreatedTenant
    {
        $this->calls[] = compact('name', 'subdomain', 'adminName', 'adminEmail');

        if ($this->behavior !== null) {
            ($this->behavior)($subdomain);
        }

        return new CreatedTenant($subdomain, 'https://endereco-da-entrega.example.com', $adminEmail, self::PASSWORD, self::SECRET);
    }
}
