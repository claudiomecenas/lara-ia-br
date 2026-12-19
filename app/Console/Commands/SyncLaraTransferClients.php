<?php

namespace App\Console\Commands;

use App\Actions\Contacts\SyncLaraTransferClients as SyncClients;
use App\Services\LaraTransfer\LaraTransferClient;
use App\Services\LaraTransfer\LaraTransferUnavailable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('laratransfer:sync-clients {--dry-run : Conta tudo, sem gravar nada}')]
#[Description('Marca os contatos que são clientes do LaraTransfer e cria os que faltam')]
class SyncLaraTransferClients extends Command
{
    public function handle(LaraTransferClient $client, SyncClients $sync): int
    {
        if (! $client->isConfigured()) {
            $this->warn('LaraTransfer não configurado.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');

        try {
            $report = $sync->handle($dryRun);
        } catch (LaraTransferUnavailable $e) {
            report($e);
            $this->error("Sincronização com o LaraTransfer falhou; nada foi gravado. {$e->getMessage()}");

            return self::FAILURE;
        } catch (Throwable $e) {
            report($e);
            $this->error("Sincronização com o LaraTransfer falhou no meio; alguns contatos podem já ter sido atualizados e a próxima execução completa o resto. {$e->getMessage()}");

            return self::FAILURE;
        }

        $this->table(['Item', 'Quantidade'], [
            ['Clientes lidos', $report->read],
            ['Contatos marcados', $report->marked],
            ['Contatos criados', $report->created],
            ['E-mails acrescentados', $report->emailsAdded],
            ['E-mails em outro contato', $report->emailsOnOtherContact],
            ['Telefone inválido', $report->invalidPhone],
            ['Telefone repetido', $report->duplicatePhone],
            ['Marcas retiradas', $report->unmarked],
            ['Mesmo contato', $report->sameContact],
            ['Telefone diferente no LaraTransfer', $report->phoneDiffers],
            ['Telefones trocados', $report->phonesChanged],
            ['Trocas aguardando conversa fechar', $report->phoneChangesWaiting],
            ['Possíveis duplicados', $report->possibleDuplicates],
        ]);

        Log::info('Sincronização dos clientes do LaraTransfer', [...$report->toArray(), 'dryRun' => $dryRun]);

        if ($dryRun) {
            $this->line('Simulação: nada foi gravado.');
        }

        return self::SUCCESS;
    }
}
