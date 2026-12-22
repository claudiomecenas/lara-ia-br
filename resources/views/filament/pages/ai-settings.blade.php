<x-filament-panels::page>
    <p class="text-sm text-gray-700 dark:text-gray-200">
        Primeira vez aqui? O
        <x-filament::link :href="$tutorialUrl">Tutorial da IA</x-filament::link>
        mostra o passo a passo, do segmento até ligar.
    </p>

    <x-filament::section heading="Situação" :id="$situationAnchor" class="scroll-mt-20" data-ai-situation>
        <div class="flex flex-col gap-4">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                    <span>A IA da empresa está</span>
                    @if ($enabled)
                        <x-filament::badge color="success">Ligada</x-filament::badge>
                    @else
                        <x-filament::badge color="gray">Desligada</x-filament::badge>
                    @endif
                </div>

                <div class="lara-touch-actions flex flex-wrap gap-3">
                    {{ $this->turnOnAction }}
                    {{ $this->turnOffAction }}
                </div>
            </div>

            <div
                @class([
                    'rounded-lg p-3 text-sm ring-1',
                    'bg-gray-50 text-gray-700 ring-gray-950/10 dark:bg-white/5 dark:text-gray-200 dark:ring-white/10' => ! $usage->isWarning() && ! $usage->isAtCap(),
                    'bg-warning-50 text-warning-700 ring-warning-600/20 dark:bg-warning-400/10 dark:text-warning-400 dark:ring-warning-400/20' => $usage->isWarning() && ! $usage->isAtCap(),
                    'bg-danger-50 text-danger-700 ring-danger-600/20 dark:bg-danger-400/10 dark:text-danger-400 dark:ring-danger-400/20' => $usage->isAtCap(),
                ])
                @if ($usage->isWarning() || $usage->isAtCap()) data-ai-usage-warning @endif
            >
                <p class="font-medium">Uso do mês: {{ $usage->messages }} de {{ $usage->cap }} mensagens da IA ({{ $usage->percent }}%)</p>

                @if ($usage->isAtCap())
                    <p class="mt-1">A IA está parada até o mês seguinte ou até o responsável pela plataforma subir o teto. A equipe continua atendendo normalmente.</p>
                @elseif ($usage->isWarning())
                    <p class="mt-1">Ao chegar ao teto, a IA para até o mês seguinte ou até o responsável pela plataforma subir o teto. A equipe continua atendendo.</p>
                @endif
            </div>

            <p class="text-sm text-gray-700 dark:text-gray-200">
                @unless ($enabled)
                    Ligar vale para o que está salvo: salve as mudanças antes.
                @endunless
                @if ($simulatorUrl !== null)
                    Converse com a IA no
                    <x-filament::link :href="$simulatorUrl" data-simulator-link>Simulador</x-filament::link>
                    para testar o que está salvo, mesmo com ela desligada.
                @endif
            </p>
        </div>
    </x-filament::section>

    <form wire:submit="save" class="flex flex-col gap-6">
        {{ $this->form }}

        <div class="lara-touch-actions flex flex-wrap gap-3">
            <x-filament::button type="submit" wire:target="save">Salvar</x-filament::button>
        </div>
    </form>

    <x-filament::section
        heading="Prévia do prompt"
        description="O texto que a IA recebe com o que está no formulário agora, sem salvar nada. Os trechos entre chaves duplas são preenchidos em cada conversa."
    >
        <div class="flex flex-col gap-4">
            <div class="lara-touch-actions">
                <x-filament::button color="gray" icon="heroicon-o-eye" wire:click="previewPrompt" wire:target="previewPrompt">Ver a prévia</x-filament::button>
            </div>

            @if ($promptPreview !== null)
                <pre
                    data-prompt-preview
                    class="max-h-[60dvh] overflow-y-auto whitespace-pre-wrap break-words rounded-lg bg-gray-50 p-3 font-sans text-sm text-gray-700 ring-1 ring-gray-950/10 dark:bg-white/5 dark:text-gray-200 dark:ring-white/10"
                >{{ $promptPreview }}</pre>
            @endif
        </div>
    </x-filament::section>
</x-filament-panels::page>
