@php
    /** @var \App\Livewire\Chat\ConversationThread $this */
    /** @var \App\Models\Conversation $conversation */
    $state = $this->whatsappState;
    $aiName = config('services.n8n.ai_name');
    // Where there is no field (no note permission), the notices still get their own slim line.
    $contextLine = 'lara-touch-actions flex flex-wrap items-center justify-end gap-x-3 gap-y-1 border-t border-gray-200 px-4 py-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] text-xs text-gray-600 dark:border-white/10 dark:text-gray-300';
@endphp

{{-- Under the messages: the tabs and the notices on one line, then the field. The two fields carry different
     keys: one is never patched into the other, so the browser state of the full field (note mode, files)
     cannot leak into the notes-only one. --}}
@if ($conversation->isWritable())
    @if (in_array($state, ['off', 'window_open'], true))
        <x-chat.composer
            wire:key="composer-full"
            placeholder="Digite uma mensagem..."
            :attachments="true"
            :can-attach="$this->canAttach"
            :notes="$this->canNote"
            :note-mode="$noteMode"
            :quick-messages-url="\App\Filament\Resources\QuickMessages\QuickMessageResource::getUrl('index')"
            :emoji="true"
            x-on:submit="$dispatch('chat-sending')"
        >
            @if ($this->colleagueName())
                <x-slot:context>@include('livewire.chat.thread-dock-context')</x-slot:context>
            @endif
        </x-chat.composer>
    @elseif ($this->canNote)
        <x-chat.composer
            wire:key="composer-notes-only"
            :notes-only="true"
            :emoji="true"
            :reply-locked="match (true) {
                $state === 'no_number' => 'Cadastre um número do WhatsApp para responder',
                $this->templates->isNotEmpty() => 'Fora da janela de 24 h: use Enviar retomada',
                default => 'Fora da janela de 24 h',
            }"
            x-on:submit="$dispatch('chat-sending')"
        >
            <x-slot:context>@include('livewire.chat.thread-dock-context')</x-slot:context>
        </x-chat.composer>
    @else
        <div data-dock-context class="{{ $contextLine }}">@include('livewire.chat.thread-dock-context')</div>
    @endif
@elseif (! $conversation->isOpen())
    <div class="border-t border-gray-200 px-4 py-2.5 text-center text-sm text-gray-500 dark:border-white/10 dark:text-gray-400">Conversa fechada</div>
@elseif ($this->canNote)
    <x-chat.composer
        wire:key="composer-notes-only"
        :notes-only="true"
        :emoji="true"
        :note-hint="'Orientação para a '.$aiName"
        x-on:submit="$dispatch('chat-sending')"
    >
        <x-slot:context>@include('livewire.chat.thread-dock-context')</x-slot:context>
    </x-chat.composer>
@else
    <div data-dock-context class="{{ $contextLine }}">@include('livewire.chat.thread-dock-context')</div>
@endif
