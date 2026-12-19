<?php

namespace App\Livewire\Simulator;

use App\Actions\Atendimento\StartSimulation;
use App\Enums\SimulationMode;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Simulation;
use App\Models\User;
use App\Services\N8n\N8nClient;
use App\Support\ContactSearch;
use App\Support\PhoneNormalizer;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Starts a simulation with the Bela: as a new lead, or as a client chosen by name (LaraTransfer
 * and Lara Atende contacts) or by a typed phone.
 */
class StartSimulationForm extends Component
{
    public bool $isClient = false;

    public ?string $phone = null;

    public ?string $manualPhone = null;

    public bool $lookupUnavailable = false;

    /**
     * Names of the last search results, by phone, so the simulation keeps the client's name.
     *
     * @var array<string, string>
     */
    #[Locked]
    public array $names = [];

    /**
     * Options for the client picker: phone => label.
     *
     * @return array<string, string>
     */
    public function search(string $query): array
    {
        $search = app(ContactSearch::class);
        $results = $search->search($query);
        $this->lookupUnavailable = $search->unavailable();

        $options = [];

        foreach ($results as $result) {
            $options[$result['phone']] = $result['label'];
            $this->names[$result['phone']] = $result['name'];
        }

        return $options;
    }

    public function start(): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        $this->authorize('create', Simulation::class);

        $phone = null;
        $clientName = null;

        if ($this->isClient) {
            [$phone, $clientName] = $this->clientPhone();
        }

        try {
            $simulation = app(StartSimulation::class)->handle(
                $this->currentUser(),
                $this->isClient ? SimulationMode::Client : SimulationMode::New,
                $phone,
                $clientName,
            );
        } catch (ConversationActionNotAllowed $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        $this->dispatch('simulation-started', simulationId: $simulation->id);
    }

    public function render(): View
    {
        return view('livewire.simulator.start-simulation-form', [
            'configured' => $this->isConfigured(),
        ]);
    }

    /**
     * The canonical phone of the client and its name: the chosen contact, or else the typed phone.
     *
     * @return array{0: string, 1: string|null}
     *
     * @throws ValidationException
     */
    private function clientPhone(): array
    {
        $chosen = PhoneNormalizer::key($this->phone);

        if ($chosen !== null) {
            return [$chosen, $this->names[$chosen] ?? null];
        }

        if (blank($this->manualPhone)) {
            throw ValidationException::withMessages(['phone' => 'Escolha um cliente ou informe o telefone.']);
        }

        $typed = PhoneNormalizer::key($this->manualPhone)
            ?? throw ValidationException::withMessages(['manualPhone' => 'Informe um telefone válido, com DDD (ex.: 11 99999-0000).']);

        return [$typed, null];
    }

    private function isConfigured(): bool
    {
        return app(N8nClient::class)->isConfigured();
    }

    private function currentUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
