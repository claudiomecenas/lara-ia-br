{{-- Phones only: leaves the open conversation and shows the list again (the Chat page listens). --}}
<button
    type="button"
    data-chat-back
    aria-label="Voltar para a lista"
    wire:click="$dispatch('conversation-closed')"
    class="flex size-11 shrink-0 items-center justify-center rounded-lg text-gray-600 hover:bg-gray-950/5 focus-visible:ring-2 focus-visible:ring-primary-600 lg:hidden dark:text-gray-300 dark:hover:bg-white/10"
>
    <x-filament::icon icon="heroicon-m-arrow-left" class="size-5" />
</button>
