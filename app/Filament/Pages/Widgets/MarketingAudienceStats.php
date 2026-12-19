<?php

namespace App\Filament\Pages\Widgets;

use App\Filament\Pages\MarketingAudience;
use App\Models\Contact;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;

/**
 * Counters over the audience the table currently shows (search and filters included).
 */
class MarketingAudienceStats extends StatsOverviewWidget
{
    use InteractsWithPageTable;

    protected ?string $pollingInterval = null;

    protected int|array|null $columns = 2;

    protected function getTablePage(): string
    {
        return MarketingAudience::class;
    }

    protected function getStats(): array
    {
        return [
            Stat::make('Contatos', Number::format($this->query()->count())),
            Stat::make('Contatos com e-mail', Number::format($this->query()->whereHas('activeEmails')->count())),
        ];
    }

    /**
     * The table's filtered query, without its ordering (it only gets in the way of aggregates).
     *
     * @return Builder<Contact>
     */
    private function query(): Builder
    {
        /** @var Builder<Contact> $query */
        $query = $this->getPageTableQuery()->reorder();

        return $query;
    }
}
