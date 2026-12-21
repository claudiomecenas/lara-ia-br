<x-filament-panels::page>
    <p class="text-sm text-gray-700 dark:text-gray-200">
        Primeira vez? O
        <x-filament::link :href="$tutorialUrl">Tutorial da Meta</x-filament::link>
        mostra, passo a passo, onde achar cada dado na Meta.
    </p>

    @if ($this->connectionReport !== null)
        <x-filament::section
            :heading="$this->connectionReport['successful'] ? 'Conexão com a Meta funcionando' : 'A conexão com a Meta falhou'"
            :icon="$this->connectionReport['successful'] ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-triangle'"
            :icon-color="$this->connectionReport['successful'] ? 'success' : 'danger'"
            data-connection-report
        >
            <p class="text-sm text-gray-700 dark:text-gray-200">{{ $this->connectionReport['message'] }}</p>

            @if ($this->connectionReport['numbers'] !== [])
                <ul class="mt-3 divide-y divide-gray-200 dark:divide-white/10">
                    @foreach ($this->connectionReport['numbers'] as $number)
                        <li class="flex flex-col gap-1 py-2 text-sm lg:flex-row lg:gap-6" data-connection-number>
                            <span class="font-medium text-gray-950 dark:text-white">{{ $number['phone'] }}</span>
                            <span class="text-gray-500 dark:text-gray-400">Id na Meta: {{ $number['id'] }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-filament::section>
    @endif

    <form wire:submit="save" class="flex flex-col gap-6">
        {{ $this->form }}

        <div>
            <x-filament::button type="submit">Salvar</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
