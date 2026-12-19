<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\Role;
use App\Models\Stage;
use App\Models\User;
use App\Support\RoleHierarchy;
use Closure;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nome')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->label('E-mail')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                TextInput::make('password')
                    ->label('Senha')
                    ->password()
                    ->revealable()
                    ->minLength(8)
                    ->maxLength(255)
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->helperText(fn (string $operation): ?string => $operation === 'edit' ? 'Deixe em branco para manter a senha atual.' : null),
                CheckboxList::make('roles')
                    ->label('Papéis')
                    ->relationship(
                        'roles',
                        'label',
                        modifyQueryUsing: fn (Builder $query): Builder => $query
                            ->where('level', '<=', RoleHierarchy::maxAssignableLevel(self::actor()))
                            ->orderBy('level'),
                    )
                    ->getOptionLabelFromRecordUsing(fn (Role $record): string => $record->displayLabel())
                    ->hidden(fn (?User $record): bool => $record !== null && $record->is(self::actor()))
                    ->rule(fn (?User $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        $sent = array_map(fn (mixed $id): string => (string) $id, is_array($value) ? $value : []);

                        if ($record !== null && $record->is(self::actor()) && $sent !== []) {
                            $fail('Você não pode alterar os próprios papéis.');

                            return;
                        }

                        $allowed = RoleHierarchy::assignableRoles(self::actor())->pluck('id')->map(fn (int $id): string => (string) $id)->all();

                        if (array_diff($sent, $allowed) !== []) {
                            $fail('Você não pode atribuir esse papel.');
                        }
                    }),
                Select::make('stages')
                    ->label('Etapas')
                    ->relationship('stages', 'name', fn (Builder $query): Builder => self::humanStages($query))
                    ->multiple()
                    ->preload()
                    ->helperText('Sem etapa, a pessoa vê os pendentes de todas.'),
            ]);
    }

    /**
     * @param  Builder<Stage>  $query
     * @return Builder<Stage>
     */
    private static function humanStages(Builder $query): Builder
    {
        return $query->active()->humanHandled()->ordered();
    }

    private static function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
