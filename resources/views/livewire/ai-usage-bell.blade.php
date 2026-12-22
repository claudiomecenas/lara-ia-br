<div>
    @if ($usage !== null)
        <div data-ai-usage x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false" class="relative">
            <button
                type="button"
                x-on:click="open = ! open"
                title="Uso da IA no mês"
                class="flex items-center gap-1 text-danger-600 hover:text-danger-700 dark:text-danger-400 dark:hover:text-danger-300"
            >
                <x-filament::icon icon="heroicon-o-chart-pie" class="size-6" />
                <x-filament::badge :color="$usage->isAtCap() ? 'danger' : 'warning'" size="sm">{{ $usage->percent }}%</x-filament::badge>
            </button>

            <div
                x-cloak
                x-show="open"
                x-transition
                class="fixed inset-x-4 top-[calc(var(--topbar-height,4rem)+0.25rem)] z-50 rounded-lg lg:absolute lg:inset-x-auto lg:end-0 lg:top-full lg:mt-2 lg:w-72 bg-white p-2 shadow-lg ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"
            >
                <p class="px-2 py-1 text-xs font-medium text-gray-500 dark:text-gray-400">Uso da IA no mês</p>
                <p class="px-2 py-1 text-sm font-medium text-gray-950 dark:text-white">{{ $usage->messages }} de {{ $usage->cap }} mensagens ({{ $usage->percent }}%)</p>
                <p class="px-2 py-1 text-xs text-gray-500 dark:text-gray-400">
                    @if ($usage->isAtCap())
                        A IA está parada até o mês seguinte ou até o teto subir. A equipe continua atendendo.
                    @else
                        Ao chegar ao teto, a IA para até o mês seguinte ou até o teto subir. A equipe continua atendendo.
                    @endif
                </p>
            </div>
        </div>
    @endif
</div>
