@php
    /** @var \App\Livewire\Chat\ConversationThread $this */
    /** @var \App\Models\Conversation $conversation */
    // By which company number the conversation happens and whether free text still goes out: chips on the
    // second line, never a band of their own. The number chip opens the switch actions when there are any.
    $number = $conversation->isWritable() && $this->whatsappState !== 'off' ? $conversation->sendingNumber() : null;
    $numberActions = $number === null ? [] : array_values(array_filter(
        [$this->switchNumberAction, $this->sendTemplateByOtherNumberAction],
        fn (\Filament\Actions\Action $action): bool => $action->isVisible(),
    ));
    $chip = 'inline-flex min-w-0 items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium';
    $previous = $this->previousCount;
    $historyLabel = 'Histórico com este contato ('.($previous === 1 ? '1 conversa anterior' : "{$previous} conversas anteriores").')';
@endphp

<header data-thread-header="desktop" class="hidden items-center justify-between gap-4 border-b border-gray-200 py-2.5 pl-4 pr-3 lg:flex dark:border-white/10">
    <div class="flex min-w-0 items-center gap-3">
        <div class="flex size-9 shrink-0 items-center justify-center rounded-full bg-gray-200 text-sm font-semibold text-gray-700 dark:bg-gray-700 dark:text-gray-200">
            {{ $conversation->contact->initial }}
        </div>
        <div class="min-w-0">
            <div class="flex min-w-0 items-center gap-2">
                <p class="truncate text-sm font-semibold text-gray-950 dark:text-white" title="{{ $conversation->contact->name }}">{{ $conversation->contact->name }}</p>
                <x-filament::badge size="sm" :color="$conversation->stageBadgeColor()" class="shrink-0">
                    {{ $conversation->stageLabel() }}
                </x-filament::badge>
            </div>
            <div data-header-meta class="mt-0.5 flex min-w-0 items-center gap-1.5 overflow-hidden whitespace-nowrap text-xs text-gray-500 dark:text-gray-400">
                <span class="shrink-0">{{ $conversation->contact->phone }}</span>
                @include('livewire.chat.profile-toggle')
                <span aria-hidden="true">·</span>
                <span data-header-assignee class="max-w-40 shrink-0 truncate font-medium text-gray-700 dark:text-gray-300">{{ $conversation->assignee?->name ?? 'Sem atendente' }}</span>

                @if ($number !== null)
                    <span aria-hidden="true">·</span>
                    @php($numberText = $number->label.' · '.$number->formattedPhone())
                    @if ($numberActions !== [])
                        <x-filament::dropdown placement="bottom-start" teleport class="min-w-0">
                            <x-slot name="trigger" class="min-w-0">
                                <button type="button" data-number-chip title="{{ $numberText }}" class="{{ $chip }} max-w-56 bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-white/10 dark:text-gray-200 dark:hover:bg-white/15">
                                    <span class="truncate">{{ $number->label }}<span class="max-xl:hidden"> · {{ $number->formattedPhone() }}</span></span>
                                    <x-filament::icon icon="heroicon-m-chevron-down" class="size-3.5 shrink-0" />
                                </button>
                            </x-slot>
                            <x-filament::dropdown.list>
                                @foreach ($numberActions as $action)
                                    {{ (clone $action)->grouped() }}
                                @endforeach
                            </x-filament::dropdown.list>
                        </x-filament::dropdown>
                    @else
                        <span data-number-chip title="{{ $numberText }}" class="{{ $chip }} max-w-56 bg-gray-100 text-gray-700 dark:bg-white/10 dark:text-gray-200">
                            <span class="truncate">{{ $number->label }}<span class="max-xl:hidden"> · {{ $number->formattedPhone() }}</span></span>
                        </span>
                    @endif

                    @if ($this->whatsappState === 'window_open')
                        <span data-window-chip="open" class="{{ $chip }} shrink-0 bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-400">
                            <span class="size-1.5 rounded-full bg-success-500" aria-hidden="true"></span>
                            Janela até {{ \App\Support\LocalTime::format($conversation->whatsappWindowEndsAt(), 'd/m H:i') }}
                        </span>
                    @elseif ($this->whatsappState === 'window_closed')
                        <span data-window-chip="closed" class="{{ $chip }} shrink-0 bg-danger-50 text-danger-700 dark:bg-danger-500/10 dark:text-danger-400">
                            <span class="size-1.5 rounded-full bg-danger-500" aria-hidden="true"></span>
                            Fora da janela de 24 h
                        </span>
                    @endif
                @endif

                @if ($closure = $this->closureLine)
                    <span aria-hidden="true">·</span>
                    <span @class([
                        'min-w-0 truncate',
                        'font-medium text-warning-700 dark:text-warning-400' => $conversation->wasClosedByAi(),
                    ]) title="{{ $closure }}">{{ $closure }}</span>
                @endif

                @if ($contactContext = $this->contactContextLine)
                    <span class="{{ $chip }} max-w-64 bg-gray-100 text-gray-600 dark:bg-white/5 dark:text-gray-400" title="{{ $contactContext }}">
                        <span class="truncate">{{ $contactContext }}</span>
                    </span>
                @endif
            </div>
        </div>
    </div>

    <div class="flex shrink-0 items-center gap-2">
        @if ($previous > 0)
            <button
                type="button"
                wire:click="toggleHistory"
                data-history-toggle
                aria-label="{{ $historyLabel }}"
                title="{{ $historyLabel }}"
                aria-pressed="{{ $this->historyOpen ? 'true' : 'false' }}"
                @class([
                    'relative flex size-9 items-center justify-center rounded-lg transition focus-visible:ring-2 focus-visible:ring-primary-600',
                    'bg-primary-50 text-primary-700 dark:bg-primary-500/10 dark:text-primary-300' => $this->historyOpen,
                    'text-gray-500 hover:bg-gray-100 hover:text-gray-700 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-gray-200' => ! $this->historyOpen,
                ])
            >
                <x-filament::icon icon="heroicon-m-clock" class="size-5" />
                <span class="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-primary-600 px-1 text-[10px] font-bold text-white">{{ $previous }}</span>
            </button>
            <span class="h-6 w-px bg-gray-200 dark:bg-white/10" aria-hidden="true"></span>
        @endif

        @foreach (\App\Livewire\Chat\ConversationThread::HEADER_ACTIONS as $actionName)
            @if ($this->{$actionName}->isVisible())
                {{-- Moving is the occasional one: icon only here, so the contact's name keeps its room. --}}
                {{ $actionName === 'moveStageAction' ? (clone $this->{$actionName})->iconButton()->tooltip('Mover de etapa') : $this->{$actionName} }}
            @endif
        @endforeach
    </div>
</header>
