<?php

namespace App\Livewire\Simulator;

use App\Actions\Atendimento\AddConversationNote;
use App\Actions\Atendimento\EvaluateSimulation;
use App\Actions\Atendimento\FinishSimulation;
use App\Actions\Atendimento\SendSimulatedLeadMessage;
use App\Enums\MessageType;
use App\Enums\SimulationOutcome;
use App\Enums\SimulationVerdict;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Livewire\Concerns\ListensOnTenantChannel;
use App\Models\Message;
use App\Models\Simulation;
use App\Models\User;
use App\Support\AiMessageBudget;
use Closure;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The tester's chat with the AI: the tester writes as the lead, the AI answers through n8n.
 *
 * @property-read Simulation $simulation
 * @property-read Collection<int, Message> $messages
 * @property-read array{kind: string, sent: int, limit: int, stage: string, note: string|null} $context
 */
class SimulationThread extends Component
{
    use ListensOnTenantChannel;

    /** Seconds the AI has to answer before the thread says she did not. */
    public const int REPLY_TIMEOUT = 60;

    #[Locked]
    public int $simulationId;

    public string $body = '';

    /** The field writes a team note (guidance for the AI's next reply) instead of a lead message. */
    public bool $noteMode = false;

    public ?string $verdict = null;

    public string $comment = '';

    /**
     * @param  array{conversation_id?: int}  $payload
     */
    #[On('echo-private:{tenantChannel},.conversation.changed')]
    public function onConversationChanged(array $payload): void
    {
        if ((int) ($payload['conversation_id'] ?? 0) !== $this->simulation->conversation_id) {
            $this->skipRender();

            return;
        }

        $this->forgetComputed();
    }

    #[Computed]
    public function simulation(): Simulation
    {
        return Simulation::query()->with('conversation.stage')->findOrFail($this->simulationId);
    }

    /**
     * The chat in order, with the team notes but without the AI's own notes (hers show in the sidebar).
     *
     * @return Collection<int, Message>
     */
    #[Computed]
    public function messages(): Collection
    {
        return $this->simulation->conversation->messages()
            ->orderBy('id')
            ->get()
            ->reject(fn (Message $message): bool => $message->type === MessageType::Note && ! $message->isTeamNote())
            ->values();
    }

    /**
     * @return array{sent: int, limit: int, stage: string, note: string|null}
     */
    #[Computed]
    public function context(): array
    {
        $conversation = $this->simulation->conversation;
        $budget = AiMessageBudget::for($conversation);

        // The AI's note: her last internal note (hand-off, closing), or the summary she closed with.
        // The summary of a simulation ended by the tester is not hers.
        $note = $conversation->messages()->where('type', MessageType::Note)->latest('id')->get()
            ->reject(fn (Message $message): bool => $message->isTeamNote() || $message->isAlertNote())->pluck('body')->first()
            ?? ($conversation->closed_by_ai ? $conversation->summary : null);

        return [
            'sent' => $budget['sent'],
            'limit' => $budget['limit'],
            'stage' => $conversation->stageLabel(),
            'note' => is_string($note) ? $note : null,
        ];
    }

    /**
     * The lead spoke last, less than a minute ago, and the AI has not answered yet.
     */
    public function isTyping(): bool
    {
        $last = $this->pendingInbound();

        return $last !== null && $last->created_at?->gt(now()->subSeconds(self::REPLY_TIMEOUT)) === true;
    }

    /**
     * The lead spoke last a minute ago or more and the AI never answered.
     */
    public function timedOut(): bool
    {
        return $this->pendingInbound() !== null && ! $this->isTyping();
    }

    public function canAct(): bool
    {
        return auth()->user()?->can('update', $this->simulation) ?? false;
    }

    public function send(): void
    {
        $this->authorize('update', $this->simulation);

        if ($this->noteMode) {
            $this->sendNote();

            return;
        }

        $this->validate(
            ['body' => ['required', 'string', 'max:4000']],
            [
                'body.required' => 'Digite a mensagem do lead.',
                'body.max' => 'A mensagem pode ter no máximo 4000 caracteres.',
            ],
        );

        $body = $this->body;
        $lastInboundId = $this->lastInboundId();

        $this->perform(fn (Simulation $simulation) => app(SendSimulatedLeadMessage::class)->handle($simulation, $body));

        // The message is kept even when the n8n call fails; clearing it avoids recording it twice on a resend.
        if ($this->lastInboundId() !== $lastInboundId) {
            $this->reset('body');
        }
    }

    /**
     * A team note: guidance the AI reads on its next reply. Calls nothing and sends no lead message.
     */
    private function sendNote(): void
    {
        $this->validate(
            ['body' => ['required', 'string', 'max:'.AddConversationNote::MAX_LENGTH]],
            [
                'body.required' => 'Digite a nota.',
                'body.max' => 'A nota pode ter no máximo '.number_format(AddConversationNote::MAX_LENGTH, 0, ',', '.').' caracteres.',
            ],
        );

        $user = $this->currentUser();
        $body = $this->body;

        if ($this->perform(fn (Simulation $simulation) => app(AddConversationNote::class)->handle($simulation->conversation, $user, $body))) {
            $this->reset('body', 'noteMode');
        }
    }

    public function finish(): void
    {
        $this->authorize('update', $this->simulation);

        $user = $this->currentUser();

        $this->perform(fn (Simulation $simulation) => app(FinishSimulation::class)->handle($simulation, SimulationOutcome::Abandoned, by: $user));
    }

    public function evaluate(): void
    {
        $this->authorize('update', $this->simulation);

        $this->validate(
            [
                'verdict' => ['required', Rule::enum(SimulationVerdict::class)],
                'comment' => ['nullable', 'string', 'max:'.EvaluateSimulation::COMMENT_MAX],
            ],
            [
                'verdict.required' => 'Diga se a IA se comportou bem.',
                'comment.max' => 'O comentário pode ter no máximo '.EvaluateSimulation::COMMENT_MAX.' caracteres.',
            ],
        );

        $user = $this->currentUser();
        $verdict = SimulationVerdict::from((string) $this->verdict);
        $comment = $this->comment;

        if ($this->perform(fn (Simulation $simulation) => app(EvaluateSimulation::class)->handle($simulation, $user, $verdict, $comment))) {
            Notification::make()->success()->title('Avaliação registrada')->send();
        }
    }

    public function newSimulation(): void
    {
        $this->dispatch('simulation-new');
    }

    public function render(): View
    {
        return view('livewire.simulator.simulation-thread');
    }

    /**
     * Runs an Action on the simulation, turning domain refusals into notifications.
     *
     * @param  Closure(Simulation): mixed  $operation
     */
    private function perform(Closure $operation): bool
    {
        try {
            $operation($this->simulation);
        } catch (ConversationActionNotAllowed $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            $this->forgetComputed();

            return false;
        }

        $this->forgetComputed();

        return true;
    }

    /**
     * The last message, notes aside, when it is the lead's and the simulation is still open. A team
     * note written while the AI replies does not hide the typing nor the timeout.
     */
    private function pendingInbound(): ?Message
    {
        if (! $this->simulation->isOpen()) {
            return null;
        }

        $last = $this->messages->last(fn (Message $message): bool => $message->type !== MessageType::Note);

        return $last?->type === MessageType::Inbound ? $last : null;
    }

    private function lastInboundId(): ?int
    {
        $id = $this->simulation->conversation->messages()->where('type', MessageType::Inbound)->max('id');

        return $id === null ? null : (int) $id;
    }

    private function forgetComputed(): void
    {
        unset($this->simulation, $this->messages, $this->context);
    }

    private function currentUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
