@php
    /** @var \App\Livewire\Chat\ConversationThread $this */
    $count = $this->previousCount;
    $label = $count === 1 ? '1 conversa anterior' : "{$count} conversas anteriores";
@endphp

@if ($count > 0)
    {{-- The past, in the panel beside the conversation: cards with a side stripe and muted messages, so it
         never mixes with the conversation in progress. Opened by the header button or the pill in the stream. --}}
    <div class="flex shrink-0 items-center justify-between gap-2 border-b border-gray-200 py-1 pl-4 pr-2 dark:border-white/10">
        <p class="min-w-0 truncate text-sm font-semibold text-gray-950 dark:text-white">
            Histórico com este contato <span class="font-normal text-gray-500 dark:text-gray-400">· {{ $label }}</span>
        </p>
        <button type="button" wire:click="toggleHistory" aria-label="Fechar histórico" title="Fechar histórico" class="flex size-11 shrink-0 items-center justify-center rounded-lg text-gray-500 transition hover:bg-gray-100 hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-primary-600 lg:size-8 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-gray-200">
            <x-filament::icon icon="heroicon-m-x-mark" class="size-5" />
        </button>
    </div>

    <div class="min-h-0 flex-1 space-y-3 overflow-y-auto bg-amber-50/60 p-3 dark:bg-amber-950/10">
                @foreach ($this->previousConversations as $previous)
                    @php
                        $messages = $this->previousMessages[$previous->id] ?? null;
                        $legacy = $previous->is_legacy;
                        $opened = \App\Support\LocalTime::format($previous->opened_at, 'd/m/Y H:i');
                        $closed = $legacy && $previous->jetsales_status !== 'closed'
                            ? 'em aberto no JetSales'
                            : (\App\Support\LocalTime::format($previous->closed_at, 'd/m/Y H:i') ?? 'em aberto');
                    @endphp
                    <x-chat.history-card
                        :variant="$legacy ? 'legacy' : 'previous'"
                        :title="$opened.' → '.$closed"
                        wire:key="previous-{{ $previous->id }}"
                    >
                        <x-slot:meta>
                            @if ($legacy)
                                · <x-filament::badge size="xs" color="gray">{{ $previous->stageLabel() }}</x-filament::badge>
                                @if ($previous->assignee)
                                    <span class="font-normal">· {{ $previous->assignee->name }}</span>
                                @endif
                            @else
                                @if ($previous->closingReason)
                                    · <x-filament::badge size="xs" color="gray">{{ $previous->closingReason->name }}</x-filament::badge>
                                @endif
                                @if ($previous->closedBy)
                                    <span class="font-normal">· fechada por {{ $previous->closedBy->name }}</span>
                                @endif
                            @endif
                        </x-slot:meta>

                        @unless ($legacy)
                            <x-slot:summary>
                                <p class="mt-1 whitespace-pre-line break-words">{{ $previous->summary ?? 'Sem resumo' }}</p>
                            </x-slot:summary>
                        @endunless

                        @if ($messages !== null)
                            <div class="mt-3 space-y-1.5 border-t border-gray-200 pt-3 dark:border-white/10">
                                @if ($this->previousHasOlder($previous->id))
                                    <div class="flex justify-center">
                                        <x-filament::button size="xs" color="gray" wire:click="loadOlderPrevious({{ $previous->id }})">
                                            Carregar mensagens anteriores
                                        </x-filament::button>
                                    </div>
                                @endif
                                @forelse ($messages as $message)
                                    <div wire:key="previous-message-{{ $message->id }}">
                                        @include('livewire.chat.message', ['message' => $message, 'archived' => true, 'canReply' => false, 'contactName' => $conversation->contact->name])
                                    </div>
                                @empty
                                    <p class="text-center text-xs text-gray-500 dark:text-gray-400">Sem mensagens</p>
                                @endforelse
                            </div>
                        @else
                            <div class="mt-2">
                                <x-filament::button size="xs" color="gray" wire:click="expandPrevious({{ $previous->id }})">
                                    Ver conversa completa
                                </x-filament::button>
                            </div>
                        @endif
                    </x-chat.history-card>
                @endforeach

                @if ($this->hasMorePrevious)
                    <div class="flex justify-center">
                        <x-filament::button size="xs" color="gray" wire:click="loadMorePrevious">Carregar mais</x-filament::button>
                    </div>
                @endif
    </div>
@endif
