<?php

namespace App\Console\Commands;

use App\Actions\Legacy\PromoteLegacyConversations as PromoteAction;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Number;

#[Signature('legacy:promote-open {--dry-run : Mostra o que seria levado ao quadro, sem alterar nada} {--days= : Só atendimentos com mensagem nos últimos N dias (padrão: 15; 0 leva todos). A etapa LOGISTICA entra sempre inteira}')]
#[Description('Virada do JetSales: leva ao quadro os atendimentos que estavam abertos no último backup importado')]
class PromoteLegacyConversations extends Command
{
    private const array REASONS = [
        'inactive' => 'Sem movimento no período',
        'has_open_conversation' => 'Contato já tem conversa aberta no Lara Atende',
        'contact_trashed' => 'Contato na lixeira',
        'no_stage' => 'Etapa excluída',
        'older_ticket' => 'Contato com outro atendimento aberto mais recente',
    ];

    public function handle(PromoteAction $promote): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $days = $this->option('days');

        if ($days !== null && (! is_string($days) || ! ctype_digit($days))) {
            $this->error('--days precisa ser um número de dias (0 leva todos)');

            return self::FAILURE;
        }

        $report = $promote->handle($dryRun, $days === null ? null : (int) $days);
        $always = implode(', ', array_filter((array) config('jetsales.promotion_always_stages'), is_string(...)));

        $this->line($report->recentDays > 0
            ? "Com mensagem nos últimos {$report->recentDays} dias (a etapa {$always} entra inteira)"
            : 'Sem filtro de data: todos os atendimentos abertos');

        $this->line('Atendimentos abertos no JetSales (candidatos): '.self::number($report->candidates));
        $this->line('  Levados ao quadro: '.self::number($report->promoted));
        $this->line('    Esperando resposta (entram como não lidos): '.self::number($report->awaitingReply));
        $this->line('    Fora da janela de 24 horas (só mensagem de retomada): '.self::number($report->outsideWindow));
        $this->line('    Em etapa inativa (mover depois): '.self::number($report->inactiveStage));
        $this->line('  Ficaram no legado: '.self::number(array_sum($report->kept)));
        $this->printCounters($report->kept, self::REASONS, '    ');
        $this->line('Por etapa:');
        $this->printCounters($report->byStage);
        $this->line('Por responsável:');
        $this->printCounters($report->byAssignee);

        if ($dryRun) {
            $this->warn('Modo de teste: nada foi alterado');
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, int>  $counters
     * @param  array<string, string>  $labels
     */
    private function printCounters(array $counters, array $labels = [], string $indent = '  '): void
    {
        arsort($counters);

        foreach ($counters as $key => $amount) {
            $this->line($indent.($labels[$key] ?? $key).': '.self::number($amount));
        }
    }

    private static function number(int $value): string
    {
        return (string) Number::format($value);
    }
}
