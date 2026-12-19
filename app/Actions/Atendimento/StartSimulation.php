<?php

namespace App\Actions\Atendimento;

use App\Enums\ContactSource;
use App\Enums\SimulationMode;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Contact;
use App\Models\Simulation;
use App\Models\Stage;
use App\Models\User;
use App\Support\ContactContext;
use App\Support\PhoneNormalizer;
use App\Support\SimulationPhones;
use Illuminate\Support\Facades\DB;

class StartSimulation
{
    public function __construct(
        private OpenConversation $openConversation,
        private ContactContext $contactContext,
    ) {}

    /**
     * Abre uma conversa simulada com a Bela: contato sintético, conversa marcada como simulação
     * na etapa da IA e o registro da simulação. No modo cliente, o telefone real só serve para
     * a consulta ao LaraTransfer e às conversas anteriores; nenhum contato real é tocado.
     */
    public function handle(User $user, SimulationMode $mode, ?string $phone = null, ?string $clientName = null): Simulation
    {
        $realPhone = null;

        if ($mode === SimulationMode::Client) {
            $realPhone = PhoneNormalizer::key((string) $phone)
                ?? throw new ConversationActionNotAllowed('Informe o telefone do cliente');
        }

        $stage = Stage::aiStage() ?? throw new ConversationActionNotAllowed('Nenhuma etapa da Bela ativa');

        $simulation = DB::transaction(function () use ($user, $mode, $realPhone, $clientName, $stage): Simulation {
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

        // Fora da transação: a consulta ao LaraTransfer pode demorar e nunca lança.
        // No modo cliente vai o telefone real; no modo novo, nada: a captura usa o telefone
        // sintético, que o LaraTransfer não conhece, e a foto sai `kind: new`.
        $this->contactContext->capture($simulation->conversation, $realPhone);

        return $simulation;
    }
}
