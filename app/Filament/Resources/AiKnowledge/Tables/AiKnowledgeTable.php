<?php

namespace App\Filament\Resources\AiKnowledge\Tables;

use App\Enums\AiKnowledgeStatus;
use App\Models\AiKnowledge;
use App\Support\LocalTime;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AiKnowledgeTable
{
    private const string EXPIRED = 'expired';

    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('title')
            ->columns([
                TextColumn::make('title')->label('Título')->searchable()->sortable(),
                TextColumn::make('content')->visibleFrom('lg')->label('O que a IA sabe')->limit(60)->searchable(),
                TextColumn::make('situation')
                    ->label('Situação')
                    ->badge()
                    ->state(fn (AiKnowledge $record): string => self::situation($record))
                    ->formatStateUsing(fn (string $state): string => self::situationLabel($state))
                    ->color(fn (string $state): string => match ($state) {
                        AiKnowledgeStatus::Active->value => 'success',
                        AiKnowledgeStatus::Testing->value => 'info',
                        self::EXPIRED => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('expires_on')
                    ->label('Vale até')
                    // A calendar day, not an instant: it has no timezone to convert.
                    ->state(fn (AiKnowledge $record): ?string => $record->expires_on?->format('d/m/Y'))
                    ->placeholder('—'),
                TextColumn::make('editor.name')->visibleFrom('lg')->label('Alterado por')->placeholder('—'),
                TextColumn::make('updated_at')->visibleFrom('lg')->label('Alterado em')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('situation')
                    ->label('Situação')
                    ->options([
                        AiKnowledgeStatus::Active->value => self::situationLabel(AiKnowledgeStatus::Active->value),
                        AiKnowledgeStatus::Testing->value => self::situationLabel(AiKnowledgeStatus::Testing->value),
                        AiKnowledgeStatus::Inactive->value => self::situationLabel(AiKnowledgeStatus::Inactive->value),
                        self::EXPIRED => self::situationLabel(self::EXPIRED),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => self::filterBySituation($query, $data['value'] ?? null)),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->authorizeIndividualRecords(),
                ]),
            ]);
    }

    /** What the list shows: expired wins over the stored status, because an expired text reaches no one. */
    private static function situation(AiKnowledge $record): string
    {
        return $record->isExpired() && $record->status !== AiKnowledgeStatus::Inactive ? self::EXPIRED : $record->status->value;
    }

    private static function situationLabel(string $situation): string
    {
        return match ($situation) {
            self::EXPIRED => 'Vencido',
            AiKnowledgeStatus::Testing->value => 'Em teste',
            default => AiKnowledgeStatus::from($situation)->label(),
        };
    }

    /**
     * @param  Builder<AiKnowledge>  $query
     * @return Builder<AiKnowledge>
     */
    private static function filterBySituation(Builder $query, mixed $situation): Builder
    {
        if (! is_string($situation) || $situation === '') {
            return $query;
        }

        $today = LocalTime::now()->toDateString();

        if ($situation === AiKnowledgeStatus::Inactive->value) {
            return $query->where('status', $situation);
        }

        if ($situation === self::EXPIRED) {
            return $query->where('status', '!=', AiKnowledgeStatus::Inactive->value)->where('expires_on', '<', $today);
        }

        return $query
            ->where('status', $situation)
            ->where(fn (Builder $query) => $query->whereNull('expires_on')->orWhere('expires_on', '>=', $today));
    }
}
