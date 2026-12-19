@php
    /** @var \App\Models\Message $message */
    // Only when the page loaded the quoted message: pages that do not (the Simulator, the Legacy) never lazy load it.
    $quoted = $message->relationLoaded('replyTo') ? $message->replyTo : null;
@endphp

@if ($quoted !== null)
    {{-- The message this one answers, above its content. A click scrolls to it and flashes it when it is on
         screen (a bubble with its id); older than what is loaded, or in a past conversation, nothing happens. --}}
    <button
        type="button"
        data-reply-quote
        data-reply-target="{{ $quoted->id }}"
        x-on:click.stop="
            const target = document.getElementById('message-' + $el.dataset.replyTarget)
            if (target) {
                target.scrollIntoView({ behavior: 'smooth', block: 'center' })
                target.classList.remove('lara-flash')
                void target.offsetWidth
                target.classList.add('lara-flash')
                setTimeout(() => target.classList.remove('lara-flash'), 1600)
            }
        "
        @class([
            'mb-1 block w-full min-w-0 rounded-md border-l-4 text-left',
            'bg-gray-950/5 px-2 py-1 dark:bg-white/10' => ! ($archived ?? false),
            'bg-gray-950/5 px-1.5 py-0.5 opacity-80 dark:bg-white/5' => $archived ?? false,
            'border-primary-400 dark:border-primary-500' => $quoted->type === \App\Enums\MessageType::Inbound,
            'border-emerald-500 dark:border-emerald-400' => $quoted->type !== \App\Enums\MessageType::Inbound,
        ])
    >
        <span class="block truncate text-xs font-semibold">{{ \App\Support\MessageQuote::author($quoted, $contactName ?? 'Cliente') }}</span>
        <span class="line-clamp-2 whitespace-normal text-xs opacity-80">{{ \App\Support\MessageQuote::excerpt($quoted) }}</span>
    </button>
@endif
