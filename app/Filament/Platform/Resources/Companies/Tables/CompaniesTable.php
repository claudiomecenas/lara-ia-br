<?php

namespace App\Filament\Platform\Resources\Companies\Tables;

use App\Actions\Platform\PlatformActionNotAllowed;
use App\Actions\Platform\SetCompanyAiCap;
use App\Models\Tenant;
use App\Support\Ai\AiUsageMeter;
use App\Support\LocalTime;
use App\Support\TenantUrl;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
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
                TextColumn::make('ai_monthly_cap')
                    ->label('Teto mensal')
                    ->state(fn (Tenant $record): string => $record->ai_monthly_cap === null
                        ? 'padrão ('.AiUsageMeter::defaultCap().')'
                        : (string) $record->ai_monthly_cap),
                TextColumn::make('created_at')
                    ->label('Criada em')
                    ->state(fn (Tenant $record): ?string => LocalTime::format($record->created_at, 'd/m/Y H:i'))
                    ->sortable(),
            ])
            ->recordActions([
                self::changeAiCapAction(),
            ]);
    }

    /**
     * The only thing of a company the list changes. The Action decides about the value again; the refusal that
     * gets past the field is about the company, and is shown as a notification.
     */
    private static function changeAiCapAction(): Action
    {
        return Action::make('changeAiCap')
            ->label('Trocar teto')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->authorize('updateAiCap')
            ->visible(fn (Tenant $record): bool => $record->isReady())
            ->modalHeading(fn (Tenant $record): string => "Trocar o teto mensal da IA de {$record->name}")
            ->modalDescription('Com o teto menor ou igual ao que a empresa já usou no mês, a IA dela para e as conversas abertas que estão com a IA passam para a equipe.')
            ->modalSubmitActionLabel('Trocar teto')
            ->modalWidth(Width::Large)
            ->fillForm(fn (Tenant $record): array => ['ai_monthly_cap' => $record->ai_monthly_cap])
            ->schema([
                TextInput::make('ai_monthly_cap')
                    ->label('Mensagens da IA por mês')
                    ->helperText(fn (): string => 'Deixe vazio para usar o padrão ('.AiUsageMeter::defaultCap().').')
                    ->integer()
                    ->minValue(0)
                    ->maxValue(SetCompanyAiCap::MAX)
                    ->autocomplete(false),
            ])
            ->action(function (Tenant $record, array $data, SetCompanyAiCap $setCompanyAiCap): void {
                try {
                    $setCompanyAiCap->handle($record->id, blank($data['ai_monthly_cap']) ? null : (int) $data['ai_monthly_cap']);
                } catch (PlatformActionNotAllowed $refusal) {
                    Notification::make()->danger()->title('Teto não trocado')->body($refusal->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title('Teto trocado')->send();
            });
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
