<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * @property int $id
 * @property string $name
 * @property string $guard_name
 * @property string $label
 * @property int $level
 * @property bool $is_system
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'guard_name', 'label', 'level', 'is_system'])]
class Role extends SpatieRole
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'is_system' => 'boolean',
        ];
    }

    /**
     * @param  Builder<Role>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('level')->orderBy('label');
    }

    public function displayLabel(): string
    {
        return $this->label !== '' ? $this->label : $this->name;
    }
}
