@php
    /** @var \App\Livewire\Chat\ConversationThread $this */
    /** @var \App\Models\Conversation $conversation */
    $primary = $this->primaryActionName();
    // While the AI holds the conversation, "Iniciar atendimento" already sits in the bar under the messages;
    // repeating it here would only take the room of the contact's name.
    $showPrimary = $primary !== null && $primary !== 'takeOverAction';
    $secondary = $this->secondaryActions();
@endphp
{{-- Phone header: one line with the way back, who it is and the action of the moment; the rest lives in the
     "more" menu and in the details that open when the name is tapped. Same actions as the desktop header. --}}
<header data-thread-header="mobile" x-data="{ details: false }" class="border-b border-gray-200 lg:hidden dark:border-white/10">
    <div class="flex items-center gap-1 py-1 pl-1 pr-2">
        @include('livewire.chat.back-button')

        <button
            type="button"
            x-on:click="details = ! details"
            x-bind:aria-expanded="details"
            aria-controls="thread-details-{{ $conversation->id }}"
            class="flex min-h-11 min-w-0 flex-1 items-center gap-2 rounded-lg px-1 text-left"
        >
            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-gray-200 text-sm font-semibold text-gray-700 dark:bg-gray-700 dark:text-gray-200">
                {{ $conversation->contact->initial }}
            </span>
            <span class="min-w-0 flex-1">
                <span class="flex items-center gap-1">
                    <span class="truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $conversation->contact->name }}</span>
                    <x-filament::icon icon="heroicon-m-chevron-down" class="size-4 shrink-0 text-gray-400 transition" x-bind:class="details && 'rotate-180'" />
                </span>
                <span class="block truncate text-xs text-gray-500">
                    {{ $conversation->stageLabel() }} · {{ $conversation->assignee?->name ?? 'Sem atendente' }}
                </span>
            </span>
        </button>

        <div class="lara-touch-actions flex shrink-0 items-center gap-1">
            @if (($previous = $this->previousCount) > 0)
                @php($historyLabel = 'Histórico com este contato ('.($previous === 1 ? '1 conversa anterior' : "{$previous} conversas anteriores").')')
                <button
                    type="button"
                    wire:click="toggleHistory"
                    aria-label="{{ $historyLabel }}"
                    title="{{ $historyLabel }}"
                    aria-pressed="{{ $this->historyOpen ? 'true' : 'false' }}"
                    @class([
                        'relative flex size-11 shrink-0 items-center justify-center rounded-lg transition',
                        'bg-primary-50 text-primary-700 dark:bg-primary-500/10 dark:text-primary-300' => $this->historyOpen,
                        'text-gray-500 dark:text-gray-400' => ! $this->historyOpen,
                    ])
                >
                    <x-filament::icon icon="heroicon-m-clock" class="size-6" />
                    <span class="absolute right-1 top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-primary-600 px-1 text-[10px] font-bold text-white">{{ $previous }}</span>
                </button>
            @endif
            @if ($showPrimary)
                {{ $this->{$primary} }}
            @endif
            @if ($secondary !== [])
                <x-filament-actions::group
                    :actions="$secondary"
                    label="Mais ações"
                    icon="heroicon-m-ellipsis-vertical"
                    color="gray"
                    size="lg"
                    dropdown-placement="bottom-end"
                />
            @endif
        </div>
    </div>

    <div id="thread-details-{{ $conversation->id }}" x-cloak x-show="details" x-collapse data-thread-details class="space-y-1.5 px-4 pb-3 text-sm text-gray-700 dark:text-gray-300">
        {{-- The whole name, for when the line above had to cut it. --}}
        <p class="break-words text-base font-semibold text-gray-950 dark:text-white">{{ $conversation->contact->name }}</p>
        <div class="flex flex-wrap items-center gap-2">
            <x-filament::badge :color="$conversation->stageBadgeColor()">
                {{ $conversation->stageLabel() }}
            </x-filament::badge>
            <span>{{ $conversation->assignee?->name ?? 'Sem atendente' }}</span>
        </div>
        <div class="flex flex-wrap items-center gap-x-4">
            <a href="tel:{{ $conversation->contact->phone }}" class="inline-flex min-h-11 items-center font-medium text-primary-600 underline dark:text-primary-400">{{ $conversation->contact->phone }}</a>
            @include('livewire.chat.profile-toggle', ['mobile' => true])
        </div>
        @if ($conversation->isWritable() && $this->whatsappState !== 'off' && ($number = $conversation->sendingNumber()) !== null)
            {{-- By which company number the conversation happens and whether free text can still go out. --}}
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                <span>{{ $number->label }} · {{ $number->formattedPhone() }}</span>
                @if ($this->whatsappState === 'window_open')
                    <span class="inline-flex items-center gap-1 rounded-full bg-success-50 px-2 py-0.5 font-medium text-success-700 dark:bg-success-500/10 dark:text-success-400">Janela até {{ \App\Support\LocalTime::format($conversation->whatsappWindowEndsAt(), 'd/m H:i') }}</span>
                @elseif ($this->whatsappState === 'window_closed')
                    <span class="inline-flex items-center gap-1 rounded-full bg-danger-50 px-2 py-0.5 font-medium text-danger-700 dark:bg-danger-500/10 dark:text-danger-400">Fora da janela de 24 h</span>
                @endif
            </div>
            @if ($this->switchNumberAction->isVisible() || $this->sendTemplateByOtherNumberAction->isVisible())
                <div class="flex flex-wrap items-center gap-x-4">
                    @if ($this->switchNumberAction->isVisible())
                        <span class="inline-flex min-h-11 items-center">{{ $this->switchNumberAction }}</span>
                    @endif
                    @if ($this->sendTemplateByOtherNumberAction->isVisible())
                        <span class="inline-flex min-h-11 items-center">{{ $this->sendTemplateByOtherNumberAction }}</span>
                    @endif
                </div>
            @endif
        @endif
        @if ($closure = $this->closureLine)
            <p @class([
                'break-words text-xs',
                'font-medium text-warning-700 dark:text-warning-400' => $conversation->wasClosedByAi(),
                'text-gray-500' => ! $conversation->wasClosedByAi(),
            ])>{{ $closure }}</p>
        @endif
        @if ($contactContext = $this->contactContextLine)
            <p class="break-words text-xs text-gray-500">{{ $contactContext }}</p>
        @endif
    </div>
</header>
