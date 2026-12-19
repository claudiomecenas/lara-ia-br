@php
    /** @var \App\Models\Message $message */
@endphp

{{-- The reply arrow beside a bubble. Desktop: shown on hover or keyboard focus of the row. Phones: a tap on the
     bubble shows it (`showReply` of the row), a tap elsewhere hides it; the long press stays free to copy text.
     Nothing goes to the server: the field hears `chat-reply` and keeps the quote until the send. --}}
<button
    type="button"
    data-reply-button
    data-reply-id="{{ $message->id }}"
    data-reply-author="{{ \App\Support\MessageQuote::author($message, $contactName ?? 'Cliente') }}"
    data-reply-excerpt="{{ \App\Support\MessageQuote::excerpt($message) }}"
    aria-label="Responder"
    title="Responder"
    x-on:click.stop="showReply = false; $dispatch('chat-reply', { id: Number($el.dataset.replyId), author: $el.dataset.replyAuthor, excerpt: $el.dataset.replyExcerpt })"
    x-bind:class="{ 'flex!': showReply }"
    class="hidden size-11 shrink-0 items-center justify-center self-center rounded-full text-gray-500 transition hover:bg-gray-200 hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-primary-600 lg:flex lg:size-8 lg:opacity-0 lg:group-hover:opacity-100 lg:group-focus-within:opacity-100 lg:focus-visible:opacity-100 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-gray-200"
>
    <x-filament::icon icon="heroicon-m-arrow-uturn-left" class="size-5 lg:size-4" />
</button>
