<div
    class="flex h-full min-h-0 flex-col"
    x-data="{
        dropping: false,
        hasFiles(event) {
            return Array.from(event.dataTransfer?.types ?? []).includes('Files')
        },
    }"
    x-init="setInterval(() => { if (! window.laraRealtime?.connected) $wire.refreshThread() }, 15000)"
    {{-- Files dragged over the conversation go to the composer's preview (it checks whether they are allowed). --}}
    x-on:dragover="if (hasFiles($event)) { $event.preventDefault(); dropping = true }"
    x-on:dragleave="if (! $el.contains($event.relatedTarget)) dropping = false"
    x-on:drop="dropping = false; if (hasFiles($event)) { $event.preventDefault(); $dispatch('chat-add-files', { files: Array.from($event.dataTransfer.files) }) }"
    x-bind:class="dropping && 'ring-2 ring-inset ring-primary-500'"
>
    @php($conversation = $this->conversation)

    @if ($conversation === null)
        @if ($conversationId !== null)
            <div class="border-b border-gray-200 p-1 lg:hidden dark:border-white/10">
                @include('livewire.chat.back-button')
            </div>
        @endif
        <div class="flex flex-1 items-center justify-center p-6 text-sm text-gray-500">
            Selecione uma conversa na lista
        </div>
    @else
        @include('livewire.chat.thread-header-mobile')

        @include('livewire.chat.thread-header-desktop')

        {{-- The messages take the whole height. The history opens beside them: on phones in their place, from lg
             over their right side (the column is narrow there), from xl next to them. --}}
        <div class="relative flex min-h-0 flex-1">
        <div
            data-message-area
            @class([
                'min-w-0 flex-1 overflow-y-auto bg-gray-50 px-3 pb-3 pt-1 [overflow-anchor:none] lg:px-5 dark:bg-gray-950/40',
                'max-lg:hidden' => $this->historyOpen || $this->profileOpen,
            ])
            x-effect="$wire.historyOpen || $wire.profileOpen || $nextTick(() => atBottom && scrollToBottom())"
            x-data="{
                atBottom: true,
                ready: false,
                loadingOlder: false,
                previousHeight: 0,
                init() {
                    this.scrollToBottom();
                    new MutationObserver(() => this.onChange()).observe(this.$refs.messages, { childList: true, subtree: true });
                    setTimeout(() => (this.ready = true), 400);
                },
                scrollToBottom() {
                    this.$el.scrollTop = this.$el.scrollHeight;
                },
                onScroll() {
                    this.atBottom = this.$el.scrollHeight - this.$el.scrollTop - this.$el.clientHeight < 80;
                },
                onChange() {
                    if (this.loadingOlder) {
                        this.$el.scrollTop = this.$el.scrollTop + (this.$el.scrollHeight - this.previousHeight);
                        this.loadingOlder = false;

                        return;
                    }

                    if (this.atBottom) {
                        this.scrollToBottom();
                    }
                },
                loadOlder() {
                    if (! this.ready || this.loadingOlder) {
                        return;
                    }

                    this.loadingOlder = true;
                    this.previousHeight = this.$el.scrollHeight;
                    $wire.loadOlderMessages();
                },
            }"
            x-on:scroll.debounce.50ms="onScroll()"
            x-on:chat-sending.window="atBottom = true"
        >
            <div x-ref="messages">
                @if ($this->hasOlderMessages)
                    <div class="flex justify-center py-2" x-intersect="loadOlder()">
                        <x-filament::button size="xs" color="gray" x-on:click="loadOlder()">
                            Carregar mensagens anteriores
                        </x-filament::button>
                    </div>
                @endif

                @if (! $this->hasOlderMessages && $this->previousCount > 0)
                    {{-- The beginning of the conversation: the way into the history, then where this one opened. --}}
                    @php($previousCount = $this->previousCount)
                    <div class="flex flex-col items-center gap-2 pb-1 pt-2">
                        <button type="button" wire:click="$set('historyOpen', true)" data-history-pill class="inline-flex min-h-11 items-center gap-1.5 rounded-full bg-white px-3 text-xs font-semibold text-primary-700 shadow-sm ring-1 ring-gray-950/10 transition hover:bg-primary-50 lg:min-h-0 lg:py-1 dark:bg-gray-800 dark:text-primary-300 dark:ring-white/10 dark:hover:bg-primary-500/10">
                            <x-filament::icon icon="heroicon-m-clock" class="size-4" />
                            {{ $previousCount === 1 ? 'Ver 1 conversa anterior' : "Ver {$previousCount} conversas anteriores" }}
                        </button>
                        <span data-current-conversation-divider class="rounded-full bg-primary-50 px-3 py-0.5 text-center text-xs font-medium text-primary-700 dark:bg-primary-500/10 dark:text-primary-300">
                            @php($openedAt = \App\Support\LocalTime::of($conversation->opened_at))
                            Conversa atual · aberta em {{ $openedAt->format('d/m/Y') }} às {{ $openedAt->format('H:i') }}
                        </span>
                    </div>
                @endif

                @php($previousDate = null)
                {{-- The reply arrow follows the full field: with the AI, outside the window or closed there is none. --}}
                @php($canReply = $this->canAttach)
                @php($contactName = $conversation->contact->name)
                @foreach ($this->messages as $message)
                    @php($messageDate = \App\Support\LocalTime::format($message->created_at, 'd/m/Y'))
                    @if ($messageDate !== $previousDate)
                        <div class="flex justify-center py-2" wire:key="date-{{ $message->id }}">
                            <span class="rounded-md bg-white px-2 py-0.5 text-xs font-medium text-gray-600 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-800 dark:text-gray-300">{{ $messageDate }}</span>
                        </div>
                        @php($previousDate = $messageDate)
                    @endif

                    <div wire:key="message-{{ $message->id }}">
                        @include('livewire.chat.message', ['message' => $message, 'whatsappOff' => $this->whatsappState === 'off', 'canRetry' => $message->type === \App\Enums\MessageType::Ai ? $conversation->isOpen() : $conversation->isWritable(), 'group' => $this->messageGroups[$message->id] ?? null, 'canReply' => $canReply, 'contactName' => $contactName])
                    </div>
                @endforeach
            </div>
        </div>

        @if ($this->historyOpen && $this->previousCount > 0)
            <aside data-history-panel class="flex min-h-0 w-full flex-1 flex-col border-gray-200 bg-white lg:absolute lg:inset-y-0 lg:right-0 lg:z-20 lg:w-[22rem] lg:flex-none lg:border-l lg:shadow-xl xl:static xl:shadow-none dark:border-white/10 dark:bg-gray-900">
                @include('livewire.chat.contact-history')
            </aside>
        @endif

        @if ($this->profileOpen && $this->profileDot !== false)
            {{-- The customer profile: on phones in place of the messages, from lg always over the right half of
                 the conversation (also from xl, unlike the history). It reads the contact when it opens. --}}
            <aside data-profile-panel
                aria-label="Cadastro do cliente"
                {{-- Esc is captured on the window, before the emoji panel, the quick messages, the merge window or a
                     Filament modal close on the same key: while any of them is open, Esc belongs to it and the profile stays. --}}
                x-data="{
                    layerOpen() {
                        return document.querySelector('.fi-modal-open') !== null
                            || Array.from(document.querySelectorAll('[data-quick-panel], [data-emoji-panel], [data-merge-modal]')).some((panel) => panel.getClientRects().length > 0)
                    },
                }"
                x-on:keydown.escape.window.capture="layerOpen() || $wire.closeProfile()"
                class="flex min-h-0 w-full flex-1 flex-col border-gray-200 bg-white lg:absolute lg:inset-y-0 lg:right-0 lg:z-20 lg:w-1/2 lg:flex-none lg:border-l lg:shadow-xl dark:border-white/10 dark:bg-gray-900"
            >
                <div class="flex shrink-0 items-center justify-between gap-2 border-b border-gray-200 py-1 pl-4 pr-2 dark:border-white/10">
                    <p class="min-w-0 truncate text-sm font-semibold text-gray-950 dark:text-white">Cadastro do cliente</p>
                    <button type="button" wire:click="closeProfile" aria-label="Fechar cadastro" title="Fechar cadastro" class="flex size-11 shrink-0 items-center justify-center rounded-lg text-gray-500 transition hover:bg-gray-100 hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-primary-600 lg:size-8 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-gray-200">
                        <x-filament::icon icon="heroicon-m-x-mark" class="size-5" />
                    </button>
                </div>
                <livewire:chat.contact-profile-panel :contact-id="$conversation->contact_id" :key="'profile-'.$conversation->contact_id" />
            </aside>
        @endif
        </div>

        @include('livewire.chat.thread-dock')
    @endif

    <x-filament-actions::modals />
</div>
