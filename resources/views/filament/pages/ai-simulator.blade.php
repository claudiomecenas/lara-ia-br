<x-filament-panels::page>
    @if ($this->simulationId === null)
        <livewire:simulator.start-simulation-form key="simulation-start" />
    @else
        <livewire:simulator.simulation-thread
            :simulation-id="$this->simulationId"
            :key="'simulation-'.$this->simulationId"
        />
    @endif
</x-filament-panels::page>
