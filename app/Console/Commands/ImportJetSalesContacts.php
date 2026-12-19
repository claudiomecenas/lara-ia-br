<?php

namespace App\Console\Commands;

use App\Actions\Contacts\ImportJetSalesContacts as ImportAction;
use App\Support\JetSales\ImportReport;
use App\Support\JetSales\JetSalesSpreadsheet;
use App\Support\LocalTime;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use InvalidArgumentException;

#[Signature('contacts:import-jetsales {file : Caminho do .xlsx exportado do JetSales} {--dry-run : Lê, decide e mostra o relatório sem gravar nada}')]
#[Description('Importa os contatos exportados do JetSales (.xlsx)')]
class ImportJetSalesContacts extends Command
{
    private const array REASONS = [
        'group' => 'Grupo',
        'invalid_phone' => 'Telefone inválido',
        'invalid_id' => 'Id do JetSales inválido',
        'duplicate_id' => 'Id repetido na planilha',
        'simulation_phone' => 'Telefone de contato do simulador',
    ];

    public function handle(ImportAction $import): int
    {
        $file = $this->argument('file');
        $dryRun = (bool) $this->option('dry-run');

        if (! is_string($file) || ! is_file($file) || ! is_readable($file)) {
            $this->error('Arquivo não encontrado: '.(is_string($file) ? $file : ''));

            return self::FAILURE;
        }

        try {
            $report = $import->handle(JetSalesSpreadsheet::rows($file), $dryRun);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (QueryException) {
            $this->error('Erro no banco durante a importação; os lotes anteriores foram gravados. Rode o comando de novo: ele continua de onde parou.');

            return self::FAILURE;
        }

        $this->printReport($report);

        if ($dryRun) {
            $this->warn('Modo de teste: nada foi gravado');
        }

        return self::SUCCESS;
    }

    private function printReport(ImportReport $report): void
    {
        $this->line("Lidos: {$report->read}");
        $this->line("Criados: {$report->created}");
        $this->line("Enriquecidos: {$report->enriched}");
        $this->line("Já importados: {$report->alreadyImported}");
        $this->line("Na lixeira (enriquecidos ou já importados, continuam na lixeira): {$report->trashed}");
        $this->line("Linhas sem data (contato fica com a data da importação): {$report->withoutDate}");
        if ($report->oldestDate !== null && $report->newestDate !== null) {
            $oldest = LocalTime::of($report->oldestDate)->format('d/m/Y');
            $newest = LocalTime::of($report->newestDate)->format('d/m/Y');
            $this->line("Datas: de {$oldest} a {$newest}");
        }
        $this->line("E-mails descartados: {$report->emailsDiscarded}");

        $skipped = array_sum(array_map('count', $report->skipped));
        $this->line("Pulados: {$skipped}");

        if ($skipped > 0) {
            $this->table(['Motivo', 'Quantidade', 'Números'], array_map(
                fn (string $reason, array $numbers): array => [self::REASONS[$reason] ?? $reason, count($numbers), implode(', ', $numbers)],
                array_keys($report->skipped),
                array_values($report->skipped),
            ));
        }
    }
}
