<?php

namespace App\Filament\Resources\Contacts\Widgets;

use App\Filament\Resources\Contacts\Pages\ListContacts;
use App\Models\Contact;
use App\Support\BrazilianStates;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;

/**
 * Counters over the contacts the table currently shows (search and filters included;
 * trashed and simulation contacts stay out, like in the table). "Criado em" is when the
 * person became a lead, so imported contacts count on their original JetSales date.
 */
class ContactStats extends StatsOverviewWidget
{
    use InteractsWithPageTable;

    protected ?string $pollingInterval = null;

    /** Two per row on phones, so the list is not pushed a whole screen down; three from lg up, as before. */
    protected int|array|null $columns = ['default' => 2, 'lg' => 3];

    protected function getTablePage(): string
    {
        return ListContacts::class;
    }

    protected function getStats(): array
    {
        // The month and the year on screen are São Paulo's; the bounds go to the queries as UTC instants.
        $now = LocalTime::now();
        $total = $this->query()->count();

        return [
            $this->totalStat($total, $now),
            $this->statesStat(),
            $this->periodStat(
                'Neste mês',
                $now->startOfMonth()->utc(),
                $now->utc(),
                $now->startOfMonth()->subMonthNoOverflow()->utc(),
                'do mês passado',
            ),
            $this->periodStat(
                'Neste ano',
                $now->startOfYear()->utc(),
                $now->utc(),
                $now->startOfYear()->subYear()->utc(),
                'de '.($now->year - 1),
            ),
            $this->topStateStat($total),
            $this->emailStat($total),
        ];
    }

    private function totalStat(int $total, CarbonImmutable $now): Stat
    {
        $lastWeek = $this->query()->where('created_at', '>=', $now->subDays(7)->utc())->count();

        return Stat::make('Total de contatos', Number::format($total))
            ->description('+'.Number::format($lastWeek).' nos últimos 7 dias');
    }

    private function statesStat(): Stat
    {
        $states = $this->query()->whereNotNull('uf')->distinct()->count('uf');
        $abroad = $this->query()->where('phone', 'not like', '+55%')->count();

        return Stat::make('Estados', $states.' de '.count(BrazilianStates::all()))
            ->description('+'.Number::format($abroad).' no exterior');
    }

    /**
     * Contacts created from $start to $end, against the same elapsed time from $previousStart,
     * never past the start of the current period (a 31st compares with all of a shorter month).
     */
    private function periodStat(
        string $label,
        CarbonImmutable $start,
        CarbonImmutable $end,
        CarbonImmutable $previousStart,
        string $previousName,
    ): Stat {
        $previousEnd = $previousStart->addSeconds((int) $start->diffInSeconds($end));
        $previousEnd = $previousEnd->greaterThan($start) ? $start : $previousEnd;

        $current = $this->query()->whereBetween('created_at', [$start, $end])->count();
        $previous = $this->query()
            ->where('created_at', '>=', $previousStart)
            ->where('created_at', $previousEnd->equalTo($start) ? '<' : '<=', $previousEnd)
            ->count();

        $stat = Stat::make($label, Number::format($current));

        if ($previous === 0) {
            return $stat->description("sem contatos no mesmo período {$previousName}");
        }

        $change = (int) round(($current - $previous) / $previous * 100);
        $arrow = $change >= 0 ? '↑' : '↓';

        return $stat
            ->description("{$arrow} ".abs($change)."% sobre o mesmo período {$previousName}")
            ->descriptionColor($change >= 0 ? 'success' : 'danger');
    }

    private function topStateStat(int $total): Stat
    {
        /** @var object{uf: string, total: int}|null $top */
        $top = $this->query()
            ->toBase()
            ->whereNotNull('uf')
            ->select('uf') // drops the table's extra columns (conversations_count)
            ->selectRaw('count(*) as total')
            ->groupBy('uf')
            ->orderByDesc('total')
            ->orderBy('uf')
            ->first();

        if ($top === null) {
            return Stat::make('Estado com mais contatos', '—');
        }

        $count = (int) $top->total;
        $word = $count === 1 ? 'contato' : 'contatos';

        return Stat::make('Estado com mais contatos', $top->uf)
            ->description(Number::format($count)." {$word} · ".$this->percent($count, $total));
    }

    private function emailStat(int $total): Stat
    {
        $withEmail = $this->query()->whereHas('activeEmails')->count();

        return Stat::make('Com e-mail', Number::format($withEmail))
            ->description($total === 0 ? '—' : $this->percent($withEmail, $total).' da base');
    }

    private function percent(int $part, int $total): string
    {
        return (int) round($part / $total * 100).'%';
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
