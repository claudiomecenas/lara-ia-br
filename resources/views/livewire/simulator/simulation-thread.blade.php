@php
    $simulation = $this->simulation;
    $context = $this->context;
    $typing = $this->isTyping();
    $canAct = $this->canAct();
@endphp

<div
    class="lara-fullbleed flex lara-screen-h lg:h-[calc(100vh-12rem)] lg:min-h-[32rem] lg:gap-4"
    @if ($typing) wire:poll.5s @endif
>
    <section class="flex min-w-0 flex-1 flex-col overflow-hidden bg-white lg:rounded-xl lg:shadow-sm lg:ring-1 lg:ring-gray-950/5 dark:bg-gray-900 dark:lg:ring-white/10">
        <header class="flex items-center justify-between gap-4 border-b border-gray-200 px-4 py-3 dark:border-white/10">
            <div class="min-w-0">
                <p class="truncate text-sm font-semibold text-gray-950 dark:text-white">
                    Simulação #{{ $simulation->id }}{{ $simulation->client_name ? ' · '.$simulation->client_name : '' }}
                </p>
                <p class="truncate text-xs text-gray-500">Você escreve como o lead; a Bela responde pelo n8n.</p>
            </div>

            @if ($simulation->isOpen() && $canAct)
                <x-filament::button
                    size="sm"
                    color="gray"
                    icon="heroicon-m-stop"
                    wire:click="finish"
                    wire:confirm="Encerrar este teste?"
                >
                    Encerrar teste
                </x-filament::button>
            @endif
        </header>

        @if ($simulation->outcome !== null)
            <div class="border-b border-gray-200 bg-gray-50 px-4 py-2 text-sm text-gray-700 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                Simulação encerrada: <span class="font-semibold">{{ $simulation->outcome->label() }}</span>@if ($simulation->closing_reason) · {{ $simulation->closing_reason }}@endif
            </div>
        @endif

        <div
            class="flex-1 overflow-y-auto bg-gray-50 px-3 py-3 lg:px-4 dark:bg-gray-950/40"
            x-data="{ init() { this.$el.scrollTop = this.$el.scrollHeight; new MutationObserver(() => (this.$el.scrollTop = this.$el.scrollHeight)).observe(this.$refs.messages, { childList: true, subtree: true }) } }"
        >
            <div x-ref="messages" class="space-y-2">
                @foreach ($this->messages as $message)
                    <div wire:key="message-{{ $message->id }}">
                        @include('livewire.simulator.message', ['message' => $message])
                    </div>
                @endforeach

                @if ($typing)
                    <p class="text-sm italic text-gray-500">Bela está digitando…</p>
                @elseif ($this->timedOut())
                    <p class="text-sm text-warning-700 dark:text-warning-400">A Bela não respondeu desta vez (veja a execução no n8n)</p>
                @endif
            </div>
        </div>

        @if ($simulation->isOpen())
            @if ($canAct)
                <x-chat.composer
                    placeholder="Escreva como o lead..."
                    notes
                    :note-mode="$this->noteMode"
                    :note-hint="'Orientação para a '.config('services.n8n.ai_name')"
                    reply-label="Como o lead"
                />
            @else
                <div class="border-t border-gray-200 p-4 text-center text-sm text-gray-500 dark:border-white/10">
                    Simulação de {{ $simulation->user->name }}
                </div>
            @endif
        @elseif (! $simulation->isEvaluated())
            @if ($canAct)
                <form wire:submit="evaluate" class="space-y-3 border-t border-gray-200 p-4 dark:border-white/10">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">A Bela se comportou bem?</p>
                    <div class="flex gap-4 text-sm text-gray-700 dark:text-gray-300">
                        <label class="flex items-center gap-2">
                            <input type="radio" wire:model="verdict" value="{{ \App\Enums\SimulationVerdict::Ok->value }}" class="text-primary-600" />
                            Sim
                        </label>
                        <label class="flex items-center gap-2">
                            <input type="radio" wire:model="verdict" value="{{ \App\Enums\SimulationVerdict::Wrong->value }}" class="text-primary-600" />
                            Não
                        </label>
                    </div>
                    @error('verdict')
                        <p class="text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                    <div>
                        <label for="simulation-comment" class="text-sm text-gray-700 dark:text-gray-300">Comentário (opcional)</label>
                        <textarea
                            id="simulation-comment"
                            wire:model="comment"
                            rows="2"
                            class="mt-1 block w-full resize-none rounded-lg border-0 bg-white px-3 py-2 text-sm text-gray-950 shadow-sm ring-1 ring-gray-950/10 focus:ring-2 focus:ring-primary-600 dark:bg-white/5 dark:text-white dark:ring-white/20"
                        ></textarea>
                        @error('comment')
                            <p class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </div>
                    <x-filament::button type="submit">Registrar avaliação</x-filament::button>
                </form>
            @else
                <div class="border-t border-gray-200 p-4 text-center text-sm text-gray-500 dark:border-white/10">
                    Aguardando a avaliação de {{ $simulation->user->name }}
                </div>
            @endif
        @else
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 p-4 text-sm dark:border-white/10">
                <div class="min-w-0 text-gray-700 dark:text-gray-300">
                    Avaliação: <span class="font-semibold">{{ $simulation->verdict?->label() }}</span>
                    @if ($simulation->comment)
                        <p class="mt-1 whitespace-pre-line break-words text-gray-500">{{ $simulation->comment }}</p>
                    @endif
                </div>
                <div class="flex items-center gap-3">
                    <a href="{{ \App\Filament\Resources\Simulations\SimulationResource::getUrl() }}" class="text-sm font-medium text-primary-600 hover:underline dark:text-primary-400">Ver simulações</a>
                    <x-filament::button icon="heroicon-m-plus" wire:click="newSimulation">Nova simulação</x-filament::button>
                </div>
            </div>
        @endif
    </section>

    <aside class="hidden w-72 shrink-0 flex-col gap-4 overflow-y-auto rounded-xl bg-white p-4 text-sm shadow-sm ring-1 ring-gray-950/5 lg:flex dark:bg-gray-900 dark:ring-white/10">
        <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Contexto</h3>
        <dl class="space-y-3">
            <div>
                <dt class="text-xs text-gray-500">Quem a Bela atende</dt>
                <dd class="text-gray-950 dark:text-white">{{ $context['kind'] }}</dd>
            </div>
            <div>
                <dt class="sr-only">Teto de mensagens</dt>
                <dd class="text-gray-950 dark:text-white">Mensagens da Bela: {{ $context['sent'] }} de {{ $context['limit'] }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500">Etapa</dt>
                <dd class="text-gray-950 dark:text-white">{{ $context['stage'] }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500">Nota da Bela</dt>
                <dd class="whitespace-pre-line break-words text-gray-950 dark:text-white">{{ $context['note'] ?? '—' }}</dd>
            </div>
        </dl>
    </aside>
</div>
