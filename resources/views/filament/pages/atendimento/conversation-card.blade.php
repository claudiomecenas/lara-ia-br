@php
    /** @var \App\Models\Conversation $conversation */
    $attention = match (true) {
        $conversation->needsAttention() && $conversation->wasHandedOff() => 'handoff',
        $conversation->needsAttention() => 'message',
        default => null,
    };
    $pinned = $conversation->isPinned();
@endphp
<article
    @if ($attention) data-attention="{{ $attention }}" @endif
    @class([
        'rounded-lg p-3 transition',
        'pr-12' => $reserveMenu ?? false,
        'bg-gray-50 dark:bg-gray-800' => $attention === null,
        'ring-1 ring-gray-950/5 dark:ring-white/10' => $attention === null && ! $pinned,
        'ring-2 ring-amber-400 dark:ring-amber-500' => $attention === null && $pinned,
        'bg-primary-50 ring-2 ring-primary-400 dark:bg-primary-950/40 dark:ring-primary-500' => $attention === 'message',
        'bg-warning-50 ring-2 ring-warning-400 dark:bg-warning-950/40 dark:ring-warning-500' => $attention === 'handoff',
    ])
>
    @if ($conversation->wasClosedByAi())
        @php($aiClosurePending = $conversation->ai_closure_reviewed_at === null)
        <div class="mb-2" data-ai-closure="{{ $aiClosurePending ? 'pending' : 'reviewed' }}">
            <x-filament::badge
                :color="$aiClosurePending ? 'warning' : 'gray'"
                icon="heroicon-m-lock-closed"
                size="sm"
                :class="$aiClosurePending ? 'ring-2 ring-warning-400 dark:ring-warning-500' : ''"
            >
                Fechada pela {{ config('services.n8n.ai_name') }}
            </x-filament::badge>
        </div>
    @endif
    @if ($conversation->lastDeliveryFailed())
        <div class="mb-2" data-delivery-failed>
            <x-filament::badge color="danger" icon="heroicon-m-exclamation-circle" size="sm">Mensagem não enviada</x-filament::badge>
        </div>
    @endif
    @if ($attention === 'handoff')
        <div class="mb-2">
            <x-filament::badge color="warning" icon="heroicon-m-arrow-right-circle" size="sm">
                Transferida pela {{ config('services.n8n.ai_name') }}
            </x-filament::badge>
        </div>
    @endif
    <div class="flex items-start gap-3">
        <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-gray-200 text-base font-semibold text-gray-700 dark:bg-gray-700 dark:text-gray-200">
            {{ $conversation->contact->initial }}
        </div>

        <div class="min-w-0 flex-1">
            <div class="flex items-center justify-between gap-2">
                <p class="truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $conversation->contact->name }}</p>
                <span class="flex shrink-0 items-center gap-1 text-xs text-gray-500">
                    @if ($pinned)
                        <span data-pinned class="text-amber-600 dark:text-amber-400"><x-icons.pin filled class="size-3.5" /></span>
                        <span class="sr-only">Fixada</span>
                    @endif
                    {{ $conversation->formattedLastActivity() }}
                </span>
            </div>

            <div class="flex items-center justify-between gap-2">
                <p class="truncate text-sm text-gray-600 dark:text-gray-300">{{ $conversation->last_message_preview ?? 'Sem mensagens' }}</p>
                @if ($conversation->unread_count > 0)
                    <span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-red-500 text-xs font-semibold text-white">
                        {{ $conversation->unread_count }}
                    </span>
                @endif
            </div>
        </div>
    </div>

    <div class="mt-3 flex items-center justify-between gap-2">
        <div class="flex items-center gap-1">
            <x-filament::badge color="danger" icon="heroicon-m-clock" size="sm">
                {{ $conversation->formattedOpenDuration() }}
            </x-filament::badge>
            @if ($conversation->isReturning())
                <x-filament::badge color="warning" icon="heroicon-m-arrow-path" size="sm">
                    Voltou · {{ $conversation->previousConversationsCount() }}
                </x-filament::badge>
            @else
                <x-filament::badge color="success" icon="heroicon-m-sparkles" size="sm">Novo</x-filament::badge>
            @endif
        </div>
        @if ($showStage ?? false)
            {{-- The team view: the column already names the attendant, the card names the stage. --}}
            <span data-card-stage="{{ $conversation->stage->name }}" class="flex min-w-0 items-center gap-1.5 text-xs text-gray-600 dark:text-gray-300">
                <span class="size-2.5 shrink-0 rounded-full" style="background-color: {{ $conversation->stage->color }}"></span>
                <span class="truncate">{{ $conversation->stage->name }}</span>
            </span>
        @else
            <span class="truncate text-xs text-gray-500">{{ $conversation->assignee?->name ?? 'Sem atendente' }}</span>
        @endif
    </div>
</article>
