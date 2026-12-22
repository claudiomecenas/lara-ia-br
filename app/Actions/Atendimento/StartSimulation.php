<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\ChecksMonthlyCap;
use App\Enums\ContactSource;
use App\Enums\SimulationMode;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Contact;
use App\Models\Simulation;
use App\Models\Stage;
use App\Models\User;
use App\Support\PhoneNormalizer;
use App\Support\SimulationPhones;
use Illuminate\Support\Facades\DB;

class StartSimulation
{
    use ChecksMonthlyCap;

    public function __construct(private OpenConversation $openConversation) {}

    /**
     * Abre uma conversa simulada com a IA: contato sintético, conversa marcada como simulação
     * na etapa da IA e o registro da simulação. No modo cliente, o telefone real só serve para
     * achar as conversas anteriores; nenhum contato real é tocado.
     */
    public function handle(User $user, SimulationMode $mode, ?string $phone = null, ?string $clientName = null): Simulation
    {
        $this->ensureBelowMonthlyCap();

        $realPhone = null;

        if ($mode === SimulationMode::Client) {
            $realPhone = PhoneNormalizer::key((string) $phone)
                ?? throw new ConversationActionNotAllowed('Informe o telefone do cliente');
        }

        $stage = Stage::aiStage() ?? throw new ConversationActionNotAllowed('Nenhuma etapa da IA ativa');

        return DB::transaction(function () use ($user, $mode, $realPhone, $clientName, $stage): Simulation {
            $contact = Contact::query()->create([
                'name' => $clientName ?? 'Simulação',
                'phone' => SimulationPhones::next(),
                'is_simulation' => true,
                'source' => ContactSource::Simulation,
            ]);

            $conversation = $this->openConversation->handle($contact, $stage);
            $conversation->forceFill(['is_simulation' => true])->save();

            return Simulation::query()->create([
                'conversation_id' => $conversation->id,
                'user_id' => $user->id,
                'mode' => $mode,
                'phone' => $realPhone,
                'client_name' => $clientName,
                'outcome' => null,
                'closing_reason' => null,
                'ai_messages' => 0,
                'verdict' => null,
                'comment' => null,
                'finished_at' => null,
            ]);
        });
    }
}
