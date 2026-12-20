<x-filament-panels::page>
    {{-- Below lg (1024px) the board is one stage per screen: a stage strip on top, columns that snap sideways and
         no dragging (cards move through their menu). From lg up it is the drag-and-drop board. Same markup for both. --}}
    @php($teamView = $this->boardView === \App\Enums\BoardView::Team)
    <div
        class="lara-fullbleed flex lara-screen-h flex-col lg:block lg:h-auto"
        data-board-view="{{ $this->boardView->value }}"
        x-data="{
            dragging: false,
            pending: false,
            active: 0,
            move: { open: false, id: null, name: '', from: null },
            transfer: { open: false, id: null, name: '', from: null },
            refresh() {
                if (this.dragging) {
                    this.pending = true

                    return
                }

                $wire.refreshBoard()
            },
            small() {
                return window.matchMedia('(max-width: 1023.98px)').matches
            },
            guardDrag(event) {
                if (this.small()) event.stopPropagation()
            },
            sync() {
                const board = this.$refs.board

                if (! this.small() || ! board.clientWidth) return

                this.active = Math.round(board.scrollLeft / board.clientWidth)

                const strip = this.$refs.strip
                const chip = strip.children[this.active]

                if (chip) strip.scrollTo({ left: chip.offsetLeft - (strip.clientWidth - chip.clientWidth) / 2, behavior: 'smooth' })
            },
            go(index) {
                const board = this.$refs.board

                board.scrollTo({ left: index * board.clientWidth, behavior: 'smooth' })
            },
            init() {
                const listen = () => {
                    const channel = window.Echo.private(@js(\App\Support\TenantChannel::name()))
                    channel.listen('.conversation.changed', () => this.refresh())
                    channel.listen('.stages.changed', () => this.refresh())
                }

                window.Echo ? listen() : window.addEventListener('EchoLoaded', listen, { once: true })
                Livewire.on('lara-realtime-reconnected', () => this.refresh())
                setInterval(() => { if (! window.laraRealtime?.connected) this.refresh() }, 15000)
            },
        }"
        x-on:pointerdown.capture="guardDrag($event)"
        x-on:mousedown.capture="guardDrag($event)"
        x-on:touchstart.capture.passive="guardDrag($event)"
        x-on:resize.window.debounce.150ms="sync()"
    >
        {{-- The view of the board ("Por etapas" | "Por time") and, in the team view, its single order. Kept per person. --}}
        <div class="flex shrink-0 items-center gap-2 border-b border-gray-200 bg-white px-3 py-2 lg:border-0 lg:bg-transparent lg:px-4 lg:pb-3 lg:pt-0 dark:border-white/10 dark:bg-gray-900 dark:lg:bg-transparent">
            <div role="group" aria-label="Visão do quadro" class="inline-flex shrink-0 rounded-lg bg-gray-100 p-0.5 ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/20">
                @foreach (\App\Enums\BoardView::cases() as $option)
                    <button
                        type="button"
                        data-board-view-option="{{ $option->value }}"
                        x-on:click="active = 0"
                        wire:click="setBoardView('{{ $option->value }}')"
                        aria-pressed="{{ $this->boardView === $option ? 'true' : 'false' }}"
                        @class([
                            'min-h-11 rounded-md px-3 text-sm font-medium transition lg:min-h-9',
                            'bg-white text-gray-950 shadow-sm dark:bg-gray-800 dark:text-white' => $this->boardView === $option,
                            'text-gray-600 hover:text-gray-950 dark:text-gray-300 dark:hover:text-white' => $this->boardView !== $option,
                        ])
                    >
                        {{ $option->label() }}
                    </button>
                @endforeach
            </div>
            @if ($teamView)
                <select
                    wire:key="team-sort-{{ $this->teamSort->value }}"
                    data-team-sort
                    aria-label="Ordem do time"
                    wire:change="setTeamSort($event.target.value)"
                    class="min-h-11 min-w-0 flex-1 truncate rounded-lg border-0 bg-gray-50 py-1 pl-2 pr-8 text-gray-700 lg:flex-none ring-1 ring-gray-950/10 focus:ring-2 focus:ring-primary-600 lg:min-h-9 lg:text-sm dark:bg-white/5 dark:text-gray-200 dark:ring-white/20"
                >
                    @foreach ([\App\Enums\StageSort::Awaiting, \App\Enums\StageSort::Recent] as $teamOrder)
                        <option value="{{ $teamOrder->value }}" @selected($this->teamSort === $teamOrder)>{{ $teamOrder->label() }}</option>
                    @endforeach
                </select>
            @else
                {{-- Not kept: a new visit opens on everyone. --}}
                <select
                    wire:model.live="person"
                    data-person-filter
                    aria-label="Filtrar por pessoa"
                    class="min-h-11 min-w-0 flex-1 truncate rounded-lg border-0 bg-gray-50 py-1 pl-2 pr-8 text-gray-700 lg:flex-none ring-1 ring-gray-950/10 focus:ring-2 focus:ring-primary-600 lg:min-h-9 lg:text-sm dark:bg-white/5 dark:text-gray-200 dark:ring-white/20"
                >
                    @foreach ($this->personOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            @endif
        </div>

        @if ($teamView)
            @include('filament.pages.atendimento.team-board', ['columns' => $this->teamColumns])
        @else
        <nav x-ref="strip" aria-label="Etapas" class="flex shrink-0 gap-2 overflow-x-auto border-b border-gray-200 bg-white px-3 py-2 [scrollbar-width:none] lg:hidden dark:border-white/10 dark:bg-gray-900">
            @foreach ($this->stages as $stage)
                @php($stageNeedsAttention = $stage->conversations->contains(fn (\App\Models\Conversation $conversation): bool => $conversation->needsAttention()))
                <button
                    type="button"
                    wire:key="stage-chip-{{ $stage->id }}"
                    data-stage-chip="{{ $stage->id }}" data-stage-chip-count="{{ $stage->conversations->count() }}" data-stage-chip-attention="{{ $stageNeedsAttention ? 'yes' : 'no' }}"
                    x-on:click="go({{ $loop->index }})"
                    x-bind:aria-current="active === {{ $loop->index }} ? 'true' : 'false'"
                    x-bind:class="active === {{ $loop->index }}
                        ? 'bg-gray-950 text-white ring-gray-950 dark:bg-white dark:text-gray-950 dark:ring-white'
                        : 'bg-white text-gray-700 ring-gray-950/10 dark:bg-white/5 dark:text-gray-200 dark:ring-white/20'"
                    class="relative flex min-h-11 shrink-0 items-center gap-2 whitespace-nowrap rounded-full px-3 text-sm font-medium ring-1 transition"
                >
                    <span class="size-2.5 shrink-0 rounded-full" style="background-color: {{ $stage->color }}"></span>
                    {{ $stage->name }}
                    <span class="text-xs opacity-70">{{ $stage->conversations->count() }}</span>
                    @if ($stageNeedsAttention)
                        <span class="absolute -right-0.5 -top-0.5 size-3 rounded-full bg-red-500 ring-2 ring-white dark:ring-gray-900"></span>
                        <span class="sr-only">tem conversa aguardando</span>
                    @endif
                </button>
            @endforeach
        </nav>

    <div
        wire:sort="reorderStages"
        x-ref="board"
        x-on:start="dragging = true"
        x-on:end="dragging = false; if (pending) { pending = false; $wire.refreshBoard() }"
        x-on:scroll.debounce.80ms="sync()"
        class="flex min-h-0 flex-1 snap-x snap-mandatory items-stretch overflow-x-auto [scrollbar-width:none] lg:snap-none lg:items-start lg:gap-4 lg:px-4 lg:pb-4 lg:pt-1 lg:[scrollbar-width:auto]"
    >
        @foreach ($this->stages as $stage)
            <section
                wire:key="stage-{{ $stage->id }}"
                data-stage-column="{{ $stage->id }}"
                wire:sort:item="{{ $stage->id }}"
                class="flex w-full shrink-0 snap-start snap-always flex-col bg-white lg:max-h-[calc(100vh-12rem)] lg:w-88 lg:rounded-xl lg:shadow-sm lg:ring-1 lg:ring-gray-950/5 dark:bg-gray-900 dark:lg:ring-white/10"
                style="border-top: 4px solid {{ $stage->color }};"
            >
                {{-- The order of the cards, picked by each user for each stage. On phones it is a row above the
                     cards; from lg up it sits in the column header, which is also the handle that drags the stage. --}}
                <header class="flex items-center justify-between gap-2 px-3 pt-3 lg:px-4 lg:py-3">
                    <h2 wire:sort:handle class="hidden min-w-0 flex-1 cursor-grab truncate text-sm font-semibold text-gray-950 lg:block dark:text-white">{{ $stage->name }}</h2>
                    <div class="flex min-w-0 flex-1 items-center justify-end gap-2 lg:flex-none">
                        {{-- Keyed by the current order: a select the user touched ignores a later `selected`, so it is rebuilt. --}}
                        <select
                            wire:key="stage-sort-{{ $stage->id }}-{{ $this->stageSorts[$stage->id]->value }}"
                            wire:sort:ignore
                            data-stage-sort="{{ $stage->id }}"
                            aria-label="Ordem de {{ $stage->name }}"
                            x-on:pointerdown.stop
                            x-on:mousedown.stop
                            wire:change="setStageSort({{ $stage->id }}, $event.target.value)"
                            class="min-h-11 w-full min-w-0 rounded-lg border-0 bg-gray-50 py-1 pl-2 pr-8 text-gray-700 ring-1 ring-gray-950/10 focus:ring-2 focus:ring-primary-600 lg:min-h-0 lg:w-auto lg:text-xs dark:bg-white/5 dark:text-gray-200 dark:ring-white/20"
                        >
                            @foreach (\App\Enums\StageSort::options() as $value => $label)
                                <option value="{{ $value }}" @selected($this->stageSorts[$stage->id]->value === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-filament::badge color="gray" class="hidden lg:inline-flex">{{ $stage->conversations->count() }}</x-filament::badge>
                    </div>
                </header>

                <ul
                    wire:sort="moveConversation"
                    wire:sort:group="conversations"
                    wire:sort:group-id="{{ $stage->id }}"
                    class="flex min-h-24 flex-1 flex-col gap-2 overflow-y-auto overscroll-y-contain px-3 pb-3 pt-2 lg:pt-0"
                >
                    @forelse ($stage->conversations as $conversation)
                        <li wire:key="conversation-{{ $conversation->id }}" wire:sort:item="{{ $conversation->id }}" class="relative lg:cursor-grab">
                            <a href="{{ \App\Filament\Pages\Chat::getUrl(['conversa' => $conversation->id]) }}" class="block" draggable="false">
                                @include('filament.pages.atendimento.conversation-card', ['conversation' => $conversation, 'reserveMenu' => true])
                            </a>
                            {{-- No transform on this button: it must not start a drag nor follow the link under it. --}}
                            <div wire:sort:ignore class="pointer-events-none absolute inset-y-0 right-1 flex cursor-default flex-col items-center justify-center">
                                @include('filament.pages.atendimento.pin-button', ['conversation' => $conversation])
                                <button
                                    type="button"
                                    data-move-menu="{{ $conversation->id }}" data-move-from="{{ $stage->id }}"
                                    aria-label="Mover {{ $conversation->contact->name }} de etapa"
                                    aria-haspopup="dialog"
                                    x-on:click="move = { open: true, id: {{ $conversation->id }}, name: @js($conversation->contact->name), from: {{ $stage->id }} }"
                                    class="pointer-events-auto flex size-11 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-950/5 hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-primary-600 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-gray-200"
                                >
                                    <x-filament::icon icon="heroicon-m-ellipsis-vertical" class="size-5" />
                                </button>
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

        @include('filament.pages.atendimento.move-sheet', ['stages' => $this->stages])
        @endif
    </div>
</x-filament-panels::page>
