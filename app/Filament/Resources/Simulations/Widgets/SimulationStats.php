<?php

namespace App\Filament\Resources\Simulations\Widgets;

use App\Enums\SimulationVerdict;
use App\Filament\Resources\Simulations\Pages\ListSimulations;
use App\Models\Simulation;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

/**
 * How the Bela is doing in the simulations the table currently shows.
 */
class SimulationStats extends StatsOverviewWidget
{
    use InteractsWithPageTable;

    protected ?string $pollingInterval = null;

    protected function getTablePage(): string
    {
        return ListSimulations::class;
    }

    protected function getStats(): array
    {
        $evaluated = $this->query()->whereNotNull('verdict')->count();
        $ok = $this->query()->where('verdict', SimulationVerdict::Ok)->count();
        $average = $this->query()->whereNotNull('outcome')->avg('ai_messages');

        return [
            Stat::make('Simulações', (string) $this->query()->count()),
            Stat::make('Comportou-se bem', $evaluated === 0 ? '—' : round($ok / $evaluated * 100).'%'),
            Stat::make('Mensagens da Bela por simulação', $average === null ? '—' : number_format((float) $average, 1, ',', '.')),
        ];
    }

    /**
     * The table's filtered query, without its ordering (it only gets in the way of aggregates).
     *
     * @return Builder<Simulation>
     */
    private function query(): Builder
    {
        /** @var Builder<Simulation> $query */
        $query = $this->getPageTableQuery()->reorder();

        return $query;
    }
}
