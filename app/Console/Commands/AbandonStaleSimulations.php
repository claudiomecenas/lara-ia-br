<?php

namespace App\Console\Commands;

use App\Actions\Atendimento\FinishSimulation;
use App\Enums\SimulationOutcome;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Simulation;
use App\Support\AiClosingReasons;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('bela:abandon-simulations')]
#[Description('Encerra como abandonadas as simulações da Bela sem atividade há mais de 2 horas')]
class AbandonStaleSimulations extends Command
{
    public function handle(FinishSimulation $finish): int
    {
        $limit = now()->subHours(2);
        $abandoned = 0;

        try {
            AiClosingReasons::resolve('other');
        } catch (ConversationActionNotAllowed $e) {
            report($e);
            $this->error('Motivo "Outro" indisponível; nenhuma simulação foi abandonada: '.$e->getMessage());

            return self::FAILURE;
        }

        Simulation::query()
            ->whereNull('outcome')
            ->eachById(function (Simulation $simulation) use ($finish, $limit, &$abandoned): void {
                $lastMessage = $simulation->conversation()->firstOrFail()->messages()->max('created_at');
                $lastActivity = $lastMessage === null
                    ? $simulation->created_at
                    : Carbon::parse($lastMessage)->max($simulation->created_at);

                if ($lastActivity->greaterThanOrEqualTo($limit)) {
                    return;
                }

                try {
                    $finish->handle($simulation, SimulationOutcome::Abandoned);
                    $abandoned++;
                } catch (ConversationActionNotAllowed $e) {
                    if ($simulation->refresh()->isOpen()) {
                        throw $e;
                    }

                    // Finished under us; skip it.
                }
            });

        $this->line(match ($abandoned) {
            0 => 'Nenhuma simulação abandonada',
            1 => '1 simulação abandonada',
            default => "{$abandoned} simulações abandonadas",
        });

        return self::SUCCESS;
    }
}
