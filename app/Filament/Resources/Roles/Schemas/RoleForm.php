<?php

namespace App\Filament\Resources\Roles\Schemas;

use App\Enums\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\RoleHierarchy;
use Closure;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission as PermissionModel;

class RoleForm
{
    public static function configure(Schema $schema): Schema
    {
        $isSystem = fn (?Role $record): bool => $record !== null && $record->is_system;

        return $schema
            ->components([
                TextInput::make('label')
                    ->label('Nome')
                    ->required()
                    ->maxLength(60)
                    ->unique(ignoreRecord: true)
                    ->disabled($isSystem)
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        $key = self::keyFor((string) $value);

                        if ($key === '') {
                            $fail('O nome precisa ter letras ou números.');

                            return;
                        }

                        if (Role::query()->where('name', $key)->where('guard_name', 'web')->exists()) {
                            $fail('Já existe um papel com esse nome.');
                        }
                    }, condition: fn (string $operation): bool => $operation === 'create'),
                TextInput::make('name')
                    ->label('Chave')
                    ->visibleOn('edit')
                    ->disabled()
                    ->dehydrated(false),
                TextInput::make('level')
                    ->label('Nível')
                    ->helperText('Quem tem um papel só gerencia usuários e papéis de nível igual ou menor ao seu.')
                    ->required()
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(fn (): int => RoleHierarchy::maxAssignableLevel(self::actor()))
                    ->default(10)
                    ->disabled($isSystem),
                CheckboxList::make('permissions')
                    ->label('Permissões')
                    ->relationship('permissions', 'name')
                    ->getOptionLabelFromRecordUsing(fn (PermissionModel $record): string => Permission::tryFrom($record->name)?->label() ?? $record->name)
                    ->columns(1),
            ]);
    }

    public static function keyFor(string $label): string
    {
        return Str::slug($label, '_');
    }

    private static function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
