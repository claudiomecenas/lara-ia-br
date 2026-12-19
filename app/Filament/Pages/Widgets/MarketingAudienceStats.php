<?php

namespace App\Filament\Pages\Widgets;

use App\Enums\LaraTransferClientType;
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

    /**
     * Three rows on the computer: contacts (two halves), clients (three thirds), then the
     * share of each kind of client (four quarters). On the phone, two per row, with the
     * recurring clients across the whole row.
     */
    protected int|array|null $columns = ['default' => 2, 'lg' => 12];

    protected function getTablePage(): string
    {
        return MarketingAudience::class;
    }

    protected function getStats(): array
    {
        $contacts = ['default' => 1, 'lg' => 6];
        $clients = ['default' => 1, 'lg' => 4];

        return [
            Stat::make('Contatos', Number::format($this->query()->count()))->columnSpan($contacts),
            Stat::make('Contatos com e-mail', Number::format($this->query()->whereHas('activeEmails')->count()))->columnSpan($contacts),
            Stat::make('Clientes', Number::format($this->query()->scopes('client')->count()))->columnSpan($clients),
            Stat::make('Clientes c/ e-mail', Number::format($this->query()->scopes('client')->whereHas('activeEmails')->count()))->columnSpan($clients),
            Stat::make('Clientes recorrentes', Number::format($this->query()->scopes('client')->scopes('recurringClient')->count()))
                ->description('2 ou mais transfers')
                ->columnSpan(['default' => 2, 'lg' => 4]),
            ...$this->clientTypeStats(),
        ];
    }

    /**
     * Share of B2C (PF), B2B (PJ and partners), international and untyped ("Indeterminado")
     * clients over every client on the table; the four add up to 100%.
     *
     * @return list<Stat>
     */
    private function clientTypeStats(): array
    {
        /** @var array<string, int> $byType */
        $byType = $this->query()->scopes('client')->toBase()
            ->select('laratransfer_client_type')->selectRaw('count(*) as total')
            ->groupBy('laratransfer_client_type')
            ->pluck('total', 'laratransfer_client_type')
            ->map(fn ($total): int => (int) $total)
            ->all();
        $clients = array_sum($byType);
        $count = fn (LaraTransferClientType ...$types): int => array_sum(array_map(fn (LaraTransferClientType $type): int => $byType[$type->value] ?? 0, $types));

        $stat = function (string $label, int $total, string $kind, int|array $span) use ($clients): Stat {
            $share = $clients === 0 ? 0 : $total * 100 / $clients;
            $people = Number::format($total).' '.($total === 1 ? 'cliente' : 'clientes');

            return Stat::make($label, Number::percentage($share, maxPrecision: 1))
                ->description($kind === '' ? $people : "{$people} · {$kind}")
                ->columnSpan($span);
        };
        $quarter = ['default' => 1, 'lg' => 3];
        $typed = $count(...LaraTransferClientType::cases());

        return [
            $stat('Clientes B2C', $count(LaraTransferClientType::PF), 'Pessoa Física', $quarter),
            $stat('Clientes B2B', $count(LaraTransferClientType::PJ, LaraTransferClientType::Partners), 'PJ e parceiros', $quarter),
            $stat('Clientes internacionais', $count(LaraTransferClientType::International), '', $quarter),
            $stat('Indeterminado', $clients - $typed, 'sem tipo no LaraTransfer', $quarter),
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
