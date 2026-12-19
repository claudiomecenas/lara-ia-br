@php
    /** @var \Illuminate\Support\Collection<int, array{key: string, name: string, kind: string, conversations: \Illuminate\Database\Eloquent\Collection<int, \App\Models\Conversation>}> $columns */
@endphp
{{-- The board by team: one column per person, one for "Sem responsável" and the AI's. Dropping a card on a
     person's column hands it over to that person, on "Sem responsável" returns it; the AI's column neither gives nor takes. Every
     column is dragged by its name into one order for everybody. Below lg it is one column per screen with the strip on top and no dragging:
     cards are transferred through their menu. --}}
<nav x-ref="strip" aria-label="Time" class="flex shrink-0 gap-2 overflow-x-auto border-b border-gray-200 bg-white px-3 py-2 [scrollbar-width:none] lg:hidden dark:border-white/10 dark:bg-gray-900">
    @foreach ($columns as $column)
        @php($columnNeedsAttention = $column['conversations']->contains(fn (\App\Models\Conversation $conversation): bool => $conversation->needsAttention()))
        <button
            type="button"
            wire:key="team-chip-{{ $column['key'] }}"
            data-team-chip="{{ $column['key'] }}" data-team-chip-count="{{ $column['conversations']->count() }}" data-team-chip-attention="{{ $columnNeedsAttention ? 'yes' : 'no' }}"
            x-on:click="go({{ $loop->index }})"
            x-bind:aria-current="active === {{ $loop->index }} ? 'true' : 'false'"
            x-bind:class="active === {{ $loop->index }}
                ? 'bg-gray-950 text-white ring-gray-950 dark:bg-white dark:text-gray-950 dark:ring-white'
                : 'bg-white text-gray-700 ring-gray-950/10 dark:bg-white/5 dark:text-gray-200 dark:ring-white/20'"
            class="relative flex min-h-11 shrink-0 items-center gap-2 whitespace-nowrap rounded-full px-3 text-sm font-medium ring-1 transition"
        >
            {{ $column['name'] }}
            <span class="text-xs opacity-70">{{ $column['conversations']->count() }}</span>
            @if ($columnNeedsAttention)
                <span class="absolute -right-0.5 -top-0.5 size-3 rounded-full bg-red-500 ring-2 ring-white dark:ring-gray-900"></span>
                <span class="sr-only">tem conversa aguardando</span>
            @endif
        </button>
    @endforeach
</nav>

<div
    wire:sort="reorderTeamColumns"
    x-ref="board"
    x-on:start="dragging = true"
    x-on:end="dragging = false; if (pending) { pending = false; $wire.refreshBoard() }"
    x-on:scroll.debounce.80ms="sync()"
    class="flex min-h-0 flex-1 snap-x snap-mandatory items-stretch overflow-x-auto [scrollbar-width:none] lg:snap-none lg:items-start lg:gap-4 lg:px-4 lg:pb-4 lg:pt-1 lg:[scrollbar-width:auto]"
>
    @foreach ($columns as $column)
        @php($fromAi = $column['kind'] === 'ai')
        <section
            wire:key="team-column-{{ $column['key'] }}"
            data-team-column="{{ $column['key'] }}"
            wire:sort:item="{{ $column['key'] }}"
            @class([
                'flex w-full shrink-0 snap-start snap-always flex-col border-t-4 bg-white lg:max-h-[calc(100vh-12rem)] lg:w-88 lg:rounded-xl lg:shadow-sm lg:ring-1 lg:ring-gray-950/5 dark:bg-gray-900 dark:lg:ring-white/10',
                'border-gray-300 dark:border-gray-600' => ! $fromAi,
                'border-primary-400 dark:border-primary-500' => $fromAi,
            ])
        >
            <header class="hidden items-center justify-between gap-2 px-4 py-3 lg:flex">
                <h2 wire:sort:handle data-team-column-handle class="min-w-0 flex-1 cursor-grab truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $column['name'] }}</h2>
                <x-filament::badge color="gray">{{ $column['conversations']->count() }}</x-filament::badge>
            </header>

            <ul
                @unless ($fromAi)
                    wire:sort="transferByDrag"
                    wire:sort:group="team"
                    wire:sort:group-id="{{ $column['key'] }}"
                @endunless
                class="flex min-h-24 flex-1 flex-col gap-2 overflow-y-auto overscroll-y-contain px-3 pb-3 pt-3 lg:pt-0"
            >
                @forelse ($column['conversations'] as $conversation)
                    <li
                        wire:key="team-conversation-{{ $conversation->id }}"
                        @if ($fromAi) wire:sort:ignore @else wire:sort:item="{{ $conversation->id }}" @endif
                        @class(['relative', 'lg:cursor-grab' => ! $fromAi])
                    >
                        <a href="{{ \App\Filament\Pages\Chat::getUrl(['conversa' => $conversation->id]) }}" class="block" draggable="false">
                            @include('filament.pages.atendimento.conversation-card', ['conversation' => $conversation, 'reserveMenu' => true, 'showStage' => true])
                        </a>
                        {{-- No transform on these buttons: they must not start a drag nor follow the link under them. --}}
                        <div wire:sort:ignore class="pointer-events-none absolute inset-y-0 right-1 flex cursor-default flex-col items-center justify-center">
                            @include('filament.pages.atendimento.pin-button', ['conversation' => $conversation])
                            @unless ($fromAi)
                                <button
                                    type="button"
                                    data-transfer-menu="{{ $conversation->id }}" data-transfer-from="{{ $column['key'] }}"
                                    aria-label="Transferir {{ $conversation->contact->name }}"
                                    aria-haspopup="dialog"
                                    x-on:click="transfer = { open: true, id: {{ $conversation->id }}, name: @js($conversation->contact->name), from: @js($column['key']) }"
                                    class="pointer-events-auto flex size-11 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-950/5 hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-primary-600 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-gray-200"
                                >
                                    <x-filament::icon icon="heroicon-m-ellipsis-vertical" class="size-5" />
                                </button>
                            @endunless
                        </div>
                    </li>
                @empty
                    <li wire:sort:ignore class="rounded-lg border border-dashed border-gray-200 p-4 text-center text-sm text-gray-500 dark:border-gray-700">
                        Nenhuma conversa
                    </li>
                @endforelse
            </ul>
        </section>
    @endforeach
</div>

{{-- One sheet for the whole team view, opened by any card's menu button: the touch-friendly way to transfer.
     A bottom sheet on phones, a small dialog on desktop. Never the AI. --}}
<div
    data-transfer-sheet
    x-cloak
    x-show="transfer.open"
    x-transition.opacity
    x-on:keydown.escape.window="transfer.open = false"
    x-on:click.self="transfer.open = false"
    class="fixed inset-0 z-50 flex items-end justify-center bg-gray-950/50 lg:items-center"
>
    <div
        role="dialog"
        aria-modal="true"
        x-bind:aria-label="'Transferir ' + transfer.name"
        x-trap.noscroll="transfer.open"
        class="max-h-[80dvh] w-full overflow-y-auto rounded-t-2xl bg-white p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] shadow-xl lg:max-w-sm lg:rounded-2xl dark:bg-gray-900"
    >
        <p class="px-2 pt-1 text-sm font-semibold text-gray-950 dark:text-white">Transferir para…</p>
        <p class="truncate px-2 pb-2 text-xs text-gray-500 dark:text-gray-400" x-text="transfer.name"></p>
        @foreach ($columns->reject(fn (array $column): bool => $column['kind'] === 'ai') as $target)
            <button
                type="button"
                wire:key="transfer-target-{{ $target['key'] }}"
                data-transfer-target="{{ $target['key'] }}"
                x-show="transfer.from !== @js($target['key'])"
                x-on:click="transfer.open = false; $wire.transferToColumn(transfer.id, @js($target['key']))"
                class="flex min-h-12 w-full items-center gap-3 rounded-lg px-3 text-left text-sm text-gray-950 hover:bg-gray-100 dark:text-white dark:hover:bg-white/10"
            >
                <span class="truncate">{{ $target['name'] }}</span>
            </button>
        @endforeach
        <button
            type="button"
            x-on:click="transfer.open = false"
            class="mt-1 flex min-h-12 w-full items-center justify-center rounded-lg px-3 text-sm font-medium text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-white/10"
        >
            Cancelar
        </button>
    </div>
</div>
