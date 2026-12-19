<?php

namespace App\Console\Commands;

use App\Actions\Contacts\HarvestEmailsFromConversation;
use App\Enums\ContactEmailAlert;
use App\Models\Conversation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

#[Signature('contacts:harvest-emails {--dry-run : Mostra o que seria gravado, sem gravar} {--open : Só as conversas abertas, com avisos (a rodada da noite)}')]
#[Description('Lê as mensagens dos clientes e guarda os e-mails encontrados na lista de cada contato')]
class HarvestContactEmails extends Command
{
    public function handle(HarvestEmailsFromConversation $harvest): int
    {
        $open = (bool) $this->option('open');
        $dryRun = (bool) $this->option('dry-run');

        $query = $open
            ? Conversation::query()->open()
            : Conversation::withLegacy();

        $query->whereHas('contact', fn (Builder $contact) => $contact->where('is_simulation', false)->whereNull('deleted_at'));

        $read = $added = $first = $typos = $other = 0;
        // The dry run undoes each conversation, so the same address would show up again in the
        // contact's next conversation: these remember what a real run would already have written.
        $seenEmails = $seenFirst = [];

        $query->chunkById(200, function ($conversations) use ($harvest, $open, $dryRun, &$read, &$added, &$first, &$typos, &$other, &$seenEmails, &$seenFirst): void {
            foreach ($conversations as $conversation) {
                if ($dryRun) {
                    // Undone one conversation at a time: a single big transaction would hold the locks for minutes.
                    DB::beginTransaction();
                }

                try {
                    $result = $harvest->handle($conversation, $open);
                } finally {
                    if ($dryRun) {
                        DB::rollBack();
                    }
                }

                $read++;

                if (! $dryRun) {
                    $added += $result->added;
                    $first += $result->firstEmail;
                    $typos += $result->suspectedTypos;
                    $other += $result->otherContact;

                    continue;
                }

                foreach ($result->emails as $email) {
                    $key = $email['contact_id'].'|'.$email['email'];

                    if (isset($seenEmails[$key])) {
                        continue;
                    }

                    $seenEmails[$key] = true;
                    $added++;
                    $typos += $email['alert'] === ContactEmailAlert::SuspectedTypo ? 1 : 0;
                    $other += $email['alert'] === ContactEmailAlert::OtherContact ? 1 : 0;
                }

                if ($result->firstEmail > 0 && ! isset($seenFirst[$conversation->contact_id])) {
                    $seenFirst[$conversation->contact_id] = true;
                    $first++;
                }
            }
        });

        $this->line("Conversas lidas: {$read}");
        $this->line("E-mails gravados: {$added}");
        $this->line("Contatos que ganharam o primeiro e-mail: {$first}");
        $this->line("Com cara de erro de digitação: {$typos}");
        $this->line("Já em outro contato: {$other}");

        if ($dryRun) {
            $this->line('Simulação: nada foi gravado.');
        }

        return self::SUCCESS;
    }
}
