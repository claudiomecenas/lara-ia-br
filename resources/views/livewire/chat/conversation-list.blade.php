<div
    class="flex h-full flex-col"
    x-data
    x-init="setInterval(() => { if (! window.laraRealtime?.connected) $wire.$refresh() }, 15000)"
>
    <nav class="flex overflow-x-auto border-b border-gray-200 [scrollbar-width:none] dark:border-white/10">
        @foreach (['ativos' => 'Ativos', 'pendentes' => 'Pendentes', 'todas' => 'Todas', 'fechados' => 'Fechados'] as $key => $label)
            <button
                type="button"
                wire:click="setTab('{{ $key }}')"
                @class([
                    'flex min-h-11 flex-1 shrink-0 items-center justify-center gap-1 whitespace-nowrap border-b-2 px-2 py-3 text-sm font-medium transition',
                    'border-primary-600 text-primary-600 dark:text-primary-400' => $tab === $key,
                    'border-transparent text-gray-500 hover:text-gray-700 dark:text-gray-400' => $tab !== $key,
                ])
            >
                {{ $label }}
                @if ($key === 'ativos')
                    <x-filament::badge size="xs" color="gray">{{ $this->counts['ativos'] }}</x-filament::badge>
                @elseif ($key === 'pendentes')
                    <x-filament::badge size="xs" :color="$this->counts['pendentes'] > 0 ? 'danger' : 'gray'">{{ $this->counts['pendentes'] }}</x-filament::badge>
                @elseif ($key === 'todas')
                    <x-filament::badge size="xs" color="gray">{{ $this->counts['todas'] }}</x-filament::badge>
                @endif
            </button>
        @endforeach
    </nav>

    <div class="space-y-2 p-3">
        @if ($tab === 'fechados')
            @php($closedByAiPending = $this->closedByAiPendingCount())
            <div class="flex">
                <button
                    type="button"
                    wire:click="toggleClosedFilter"
                    data-closed-filter-count="{{ $closedByAiPending }}"
                    aria-pressed="{{ $closedFilter === \App\Livewire\Chat\ConversationList::CLOSED_BY_AI ? 'true' : 'false' }}"
                    @class([
                        'inline-flex min-h-11 items-center gap-2 rounded-full px-3 py-1 text-xs font-medium ring-1 transition lg:min-h-0',
                        'bg-warning-50 text-warning-700 ring-warning-400 dark:bg-warning-950/40 dark:text-warning-300 dark:ring-warning-500' => $closedFilter === \App\Livewire\Chat\ConversationList::CLOSED_BY_AI,
                        'bg-white text-gray-600 ring-gray-950/10 hover:bg-gray-50 dark:bg-white/5 dark:text-gray-300 dark:ring-white/20' => $closedFilter !== \App\Livewire\Chat\ConversationList::CLOSED_BY_AI,
                    ])
                >
                    Fechadas pela IA
                    <x-filament::badge size="xs" :color="$closedByAiPending > 0 ? 'warning' : 'gray'">{{ $closedByAiPending }}</x-filament::badge>
                </button>
            </div>
        @endif
        <div class="flex items-center gap-2">
            <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass" class="min-w-0 flex-1">
                <x-filament::input type="search" wire:model.live.debounce.400ms="search" placeholder="Buscar por nome ou telefone" />
            </x-filament::input.wrapper>
            {{-- Start a conversation with a contact: an icon, to leave the room to the search. --}}
            <div class="shrink-0" data-start-conversation>
                {{ ($this->startConversationAction)->iconButton()->tooltip('Nova conversa')->size('lg') }}
            </div>
        </div>
    </div>

    <ul class="flex-1 space-y-2 overflow-y-auto px-3 pb-3">
        @forelse ($this->conversations as $conversation)
            @php($canPin = $conversation->isOpen())
            <li wire:key="chat-conversation-{{ $conversation->id }}" class="relative">
                <button
                    type="button"
                    wire:click="select({{ $conversation->id }})"
                    @class([
                        'block w-full rounded-lg text-left',
                        'ring-2 ring-primary-500' => $conversation->id === $selectedConversationId,
                    ])
                >
                    @include('filament.pages.atendimento.conversation-card', ['conversation' => $conversation, 'reserveMenu' => $canPin])
                    @if ($tab === 'fechados' && $conversation->closed_conversations_count > 1)
                        <span data-closed-count="{{ $conversation->closed_conversations_count }}" class="mt-1 block px-1 text-xs text-gray-500 dark:text-gray-400">
                            {{ $conversation->closed_conversations_count }} conversas fechadas · as anteriores estão no histórico
                        </span>
                    @endif
                </button>
                @if ($canPin)
                    {{-- Outside the button that opens the conversation: a button inside a button is invalid. --}}
                    <div class="pointer-events-none absolute right-1 top-1">
                        @include('filament.pages.atendimento.pin-button', ['conversation' => $conversation])
                    </div>
                @endif
            </li>
        @empty
            <li class="p-6 text-center text-sm text-gray-500">Nenhuma conversa</li>
        @endforelse
    </ul>

    <x-filament-actions::modals />
</div>
