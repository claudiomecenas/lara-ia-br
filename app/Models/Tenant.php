<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

/**
 * One company: a row of the central database, with its own database and its own subdomain.
 * The id is the subdomain. A company only answers once it is ready (every creation step done).
 *
 * @property string $id the subdomain
 * @property string $name
 * @property Carbon|null $ready_at
 * @property int|null $ai_monthly_cap how many AI messages it may use in a month; null follows the default of the platform
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['id', 'name', 'ready_at'])]
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase;
    use HasDomains;

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * The real columns of the table; anything else the package sets goes into the "data" column.
     *
     * @return list<string>
     */
    public static function getCustomColumns(): array
    {
        return ['id', 'name', 'ready_at', 'ai_monthly_cap', 'created_at', 'updated_at'];
    }

    /**
     * The id is given by whoever creates the company (the subdomain), never generated nor incremented.
     */
    public function getIncrementing(): bool
    {
        return false;
    }

    public function shouldGenerateId(): bool
    {
        return false;
    }

    public function getKeyType(): string
    {
        return 'string';
    }

    /**
     * The name of the company's database: the configured prefix plus the subdomain, "-" turned into "_".
     */
    public function databaseName(): string
    {
        return config('tenancy.database.prefix').str_replace('-', '_', $this->id).config('tenancy.database.suffix');
    }

    public function isReady(): bool
    {
        return $this->ready_at !== null;
    }

    /**
     * Only the companies that finished every creation step.
     *
     * @param  Builder<Tenant>  $query
     */
    #[Scope]
    protected function ready(Builder $query): void
    {
        $query->whereNotNull('ready_at');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ready_at' => 'datetime',
            'ai_monthly_cap' => 'integer',
        ];
    }
}
