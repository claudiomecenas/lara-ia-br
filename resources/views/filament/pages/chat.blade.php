<x-filament-panels::page>
    {{-- Below lg (1024px) one panel at a time: the list, or the open conversation with a way back.
         The list stays mounted (only hidden) so its tab, search and scroll survive the round trip. --}}
    @php($open = $this->conversationId !== null)
    <div
        data-mobile-panel="{{ $open ? 'thread' : 'list' }}"
        @if ($open) data-chat-open="true" @endif
        class="lara-fullbleed flex lara-screen-h lg:h-[calc(100vh-8rem)] lg:min-h-[32rem] lg:gap-4"
    >
        <section @class([
            'w-full shrink-0 flex-col overflow-hidden bg-white lg:flex lg:w-96 lg:rounded-xl lg:shadow-sm lg:ring-1 lg:ring-gray-950/5 dark:bg-gray-900 dark:lg:ring-white/10',
            'flex' => ! $open,
            'hidden' => $open,
        ])>
            <livewire:chat.conversation-list :selected-conversation-id="$this->conversationId" />
        </section>

        <section @class([
            'min-w-0 flex-1 flex-col overflow-hidden bg-white lg:flex lg:rounded-xl lg:shadow-sm lg:ring-1 lg:ring-gray-950/5 dark:bg-gray-900 dark:lg:ring-white/10',
            'flex' => $open,
            'hidden' => ! $open,
        ])>
            <livewire:chat.conversation-thread
                :conversation-id="$this->conversationId"
                :key="'thread-'.($this->conversationId ?? 'none')"
            />
        </section>
    </div>
</x-filament-panels::page>
