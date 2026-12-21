<?php

namespace App\Filament\Platform\Resources\Companies\Tables;

use App\Models\Tenant;
use App\Support\LocalTime;
use App\Support\TenantUrl;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class CompaniesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Nenhuma empresa ainda')
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->wrap()
                    ->sortable(),
                TextColumn::make('id')
                    ->label('Subdomínio')
                    ->formatStateUsing(fn (Tenant $record): string|HtmlString => $record->isReady() ? self::link($record) : $record->id)
                    ->sortable(),
                TextColumn::make('ready_at')
                    ->label('Situação')
                    ->badge()
                    ->state(fn (Tenant $record): string => $record->isReady() ? 'pronta' : 'não pronta')
                    ->color(fn (Tenant $record): string => $record->isReady() ? 'success' : 'warning'),
                TextColumn::make('created_at')
                    ->label('Criada em')
                    ->state(fn (Tenant $record): ?string => LocalTime::format($record->created_at, 'd/m/Y H:i'))
                    ->sortable(),
            ]);
    }

    /**
     * The address of the company in a new tab. Written here because the link of a Filament column has no `rel`.
     */
    private static function link(Tenant $tenant): HtmlString
    {
        return new HtmlString(sprintf(
            '<a href="%s" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center font-medium text-primary-600 underline lg:min-h-0 dark:text-primary-400">%s</a>',
            e(TenantUrl::base($tenant)),
            e($tenant->id),
        ));
    }
}
