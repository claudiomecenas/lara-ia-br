<?php

namespace App\Filament\Resources\Simulations\Tables;

use App\Enums\SimulationMode;
use App\Enums\SimulationOutcome;
use App\Enums\SimulationVerdict;
use App\Models\Simulation;
use App\Support\LocalTime;
use App\Support\PhoneNormalizer;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SimulationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Data')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('user.name')->visibleFrom('md')
                    ->label('Testador'),
                TextColumn::make('mode')->visibleFrom('md')
                    ->label('Começo')
                    ->state(fn (Simulation $record): string => self::start($record)),
                TextColumn::make('ai_messages')->visibleFrom('md')
                    ->label('Mensagens da Bela')
                    ->sortable(),
                TextColumn::make('outcome')
                    ->label('Desfecho')
                    ->badge()
                    ->state(fn (Simulation $record): string => $record->outcome?->label() ?? 'Em andamento')
                    ->color(fn (Simulation $record): string => match ($record->outcome) {
                        SimulationOutcome::Handoff => 'success',
                        SimulationOutcome::Closed => 'warning',
                        SimulationOutcome::Abandoned, null => 'gray',
                    }),
                TextColumn::make('verdict')
                    ->label('Avaliação')
                    ->badge()
                    ->formatStateUsing(fn (SimulationVerdict $state): string => $state->label())
                    ->color(fn (SimulationVerdict $state): string => match ($state) {
                        SimulationVerdict::Ok => 'success',
                        SimulationVerdict::Wrong => 'danger',
                    })
                    ->placeholder('—'),
                TextColumn::make('comment')->visibleFrom('lg')
                    ->label('Comentário')
                    ->limit(40)
                    ->tooltip(fn (Simulation $record): ?string => $record->comment)
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('outcome')
                    ->label('Desfecho')
                    ->options(self::labels(SimulationOutcome::cases())),
                SelectFilter::make('verdict')
                    ->label('Avaliação')
                    ->options(self::labels(SimulationVerdict::cases())),
                SelectFilter::make('user_id')
                    ->label('Testador')
                    ->relationship('user', 'name'),
                Filter::make('period')
                    ->label('Período')
                    ->schema([
                        DatePicker::make('from')->label('De'),
                        DatePicker::make('until')->label('Até'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->where('created_at', '>=', LocalTime::dayStart($date)))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->where('created_at', '<=', LocalTime::dayEnd($date)))),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    /**
     * "Lead novo", or the client the tester played (by name, or by phone when the name is unknown).
     */
    public static function start(Simulation $simulation): string
    {
        if ($simulation->mode === SimulationMode::New) {
            return 'Lead novo';
        }

        return 'Cliente: '.($simulation->client_name ?? PhoneNormalizer::format($simulation->phone) ?? '—');
    }

    /**
     * @param  list<SimulationOutcome|SimulationVerdict>  $cases
     * @return array<string, string>
     */
    private static function labels(array $cases): array
    {
        $labels = [];

        foreach ($cases as $case) {
            $labels[$case->value] = $case->label();
        }

        return $labels;
    }
}
