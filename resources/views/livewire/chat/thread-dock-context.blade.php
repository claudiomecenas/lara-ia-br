@php
    /** @var \App\Livewire\Chat\ConversationThread $this */
    /** @var \App\Models\Conversation $conversation */
    // The notices of the conversation, on the line of the reply tabs: whose it is, why free text cannot go
    // out, and the AI's state with its buttons. Short texts; the line may wrap, the buttons never hide.
    $aiName = config('services.n8n.ai_name');
    $state = $this->whatsappState;
@endphp

@if ($conversation->isWritable())
    @if ($colleague = $this->colleagueName())
        <span class="inline-flex min-w-0 items-center gap-1.5">
            <x-filament::icon icon="heroicon-m-user" class="size-4 shrink-0 text-gray-400" />
            <span class="truncate">{{ in_array($state, ['off', 'window_open'], true) ? "Conversa de {$colleague} · ao responder, passa para você" : "Conversa de {$colleague}" }}</span>
        </span>
    @endif

    @if ($state === 'no_number')
        <span data-whatsapp-notice="no_number" role="status" class="font-medium text-danger-700 dark:text-danger-400">Cadastre um número do WhatsApp para responder.</span>
    @elseif ($state === 'window_closed')
        <span data-whatsapp-notice="window_closed" class="inline-flex flex-wrap items-center justify-end gap-x-2 gap-y-1">
            <span role="status" class="font-medium text-danger-700 dark:text-danger-400">Só mensagem de retomada aprovada</span>
            @if ($this->templates->isNotEmpty())
                {{ $this->sendTemplateAction }}
            @else
                <span>Nenhum modelo de mensagem cadastrado.</span>
            @endif
        </span>
    @endif
@else
    <span class="inline-flex items-center gap-1.5 font-medium text-gray-700 dark:text-gray-200">
        <x-filament::icon icon="heroicon-m-sparkles" class="size-4 shrink-0 text-info-500" />
        Com a {{ $aiName }}
    </span>
    @if ($since = $this->aiReplyFailedSince)
        <span data-ai-reply-failed title="A {{ $aiName }} não respondeu desde {{ $since }}" class="inline-flex items-center gap-1 rounded-full bg-danger-50 px-2 py-0.5 font-medium text-danger-700 dark:bg-danger-500/10 dark:text-danger-400">
            <x-filament::icon icon="heroicon-m-exclamation-triangle" class="size-3.5 shrink-0" />
            Sem resposta desde {{ $since }}
        </span>
    @endif
    @if ($this->requestAiReplyAction->isVisible())
        {{ (clone $this->requestAiReplyAction)->size(\Filament\Support\Enums\Size::Small) }}
    @endif
    @if ($this->takeOverAction->isVisible())
        {{ (clone $this->takeOverAction)->size(\Filament\Support\Enums\Size::Small) }}
    @endif
@endif
