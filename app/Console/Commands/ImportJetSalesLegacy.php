<?php

namespace App\Console\Commands;

use App\Actions\Legacy\ImportJetSalesLegacy as ImportAction;
use App\Support\JetSales\LegacyImportReport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Number;
use InvalidArgumentException;

#[Signature('legacy:import-jetsales {directory : Pasta do backup do JetSales (tickets.csv e messages.csv)} {--dry-run : Lê, decide e mostra o relatório sem gravar nada}')]
#[Description('Importa os atendimentos e as mensagens do backup do JetSales como legado')]
class ImportJetSalesLegacy extends Command
{
    private const array CONTACT_REASONS = [
        'group' => 'Grupo',
        'invalid_phone' => 'Telefone inválido',
        'invalid_id' => 'Id do JetSales inválido',
        'duplicate_id' => 'Id repetido no arquivo',
        'simulation_phone' => 'Telefone de contato do simulador',
    ];

    private const array TICKET_REASONS = [
        'contact_not_found' => 'Contato não encontrado no Lara Atende',
        'invalid_row' => 'Linha com id ou data inválidos',
    ];

    private const array MESSAGE_REASONS = [
        'malformed_line' => 'Linha quebrada no arquivo',
        'invalid_row' => 'Linha com id ou data inválidos',
        'reaction' => 'Reação',
        'revoked' => 'Mensagem apagada',
        'empty' => 'Texto vazio',
        'ticket_skipped' => 'De atendimento pulado',
        'ticket_not_found' => 'De atendimento que não está no backup',
        'ticket_on_board' => 'De atendimento que já está no quadro',
    ];

    private const array STATUSES = ['open' => 'Aberto', 'pending' => 'Pendente', 'closed' => 'Fechado'];

    public function handle(ImportAction $import): int
    {
        $directory = $this->argument('directory');
        $dryRun = (bool) $this->option('dry-run');

        if (! is_string($directory) || ! is_dir($directory)) {
            $this->error('Pasta não encontrada: '.(is_string($directory) ? $directory : ''));

            return self::FAILURE;
        }

        try {
            $report = $import->handle($directory, $dryRun);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (QueryException $e) {
            report($e);
            $this->error('Erro no banco durante a importação; o que já foi gravado continua gravado. Rode o comando de novo: ele continua de onde parou.');

            return self::FAILURE;
        }

        $this->printReport($report);

        if ($dryRun) {
            $this->warn('Modo de teste: nada foi gravado');
        }

        return self::SUCCESS;
    }

    private function printReport(LegacyImportReport $report): void
    {
        $this->line('Contatos do backup que o Lara Atende ainda não tinha:');
        $this->line('  Criados: '.self::number($report->contactsCreated));
        $this->line('  Ligados a um contato existente (mesmo telefone): '.self::number($report->contactsLinked));
        $this->line('  Deixados de fora: '.self::number(array_sum($report->contactsSkipped)));
        $this->printCounters($report->contactsSkipped, self::CONTACT_REASONS, '    ');

        $this->line('Atendimentos lidos: '.self::number($report->ticketsRead));
        $this->line('  Criados: '.self::number($report->ticketsCreated));
        $this->line('  Atualizados: '.self::number($report->ticketsUpdated));
        $this->line('  Já no quadro (não tocados): '.self::number($report->ticketsOnBoard));
        $this->line('  Pulados: '.self::number(array_sum($report->ticketsSkipped)));
        $this->printCounters($report->ticketsSkipped, self::TICKET_REASONS, '    ');

        $this->line('Por etapa:');
        $this->printCounters($report->byStage);
        $this->line('Por responsável:');
        $this->printCounters($report->byAssignee);
        $this->line('Por situação no JetSales:');
        $this->printCounters($report->byStatus, self::STATUSES);

        $this->line('Mensagens lidas: '.self::number($report->messagesRead));
        $this->line('  Novas: '.self::number($report->messagesCreated));
        $this->line('  Já importadas: '.self::number($report->messagesAlreadyImported));
        $this->line('  Puladas: '.self::number(array_sum($report->messagesSkipped)));
        $this->printCounters($report->messagesSkipped, self::MESSAGE_REASONS, '    ');

        $this->line('Mensagens da empresa por autor:');
        $this->printCounters($report->byAuthor);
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
