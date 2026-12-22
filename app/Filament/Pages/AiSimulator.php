<?php

namespace App\Filament\Pages;

use App\Models\Simulation;
use App\Support\Ai\AiSettings;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

/**
 * Where the team chats with the AI as if it were a lead, to test her before she answers real leads.
 */
class AiSimulator extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static ?string $navigationLabel = 'Simulador da IA';

    protected static ?string $title = 'Simulador da IA';

    protected static ?string $slug = 'simulador';

    protected string $view = 'filament.pages.ai-simulator';

    #[Url(as: 'simulacao')]
    public ?int $simulationId = null;

    /** The menu group carries the name the AI answers by, the same value the panel registers. */
    public static function getNavigationGroup(): string
    {
        return AiSettings::name();
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', Simulation::class) ?? false;
    }

    public function mount(): void
    {
        if ($this->simulationId !== null && ! Simulation::query()->whereKey($this->simulationId)->exists()) {
            $this->simulationId = null;
        }

        $this->simulationId ??= Simulation::query()
            ->where('user_id', auth()->id())
            ->whereNull('outcome')
            ->latest('id')
            ->value('id');
    }

    #[On('simulation-started')]
    public function openSimulation(int $simulationId): void
    {
        $this->simulationId = $simulationId;
    }

    #[On('simulation-new')]
    public function newSimulation(): void
    {
        $this->simulationId = null;
    }
}
