@props([
    'title' => '',
])

{{-- A closed conversation of the contact, in the history panel. --}}
<article
    data-history-variant="previous"
    {{ $attributes->class('rounded-md border-l-4 border-gray-400 bg-white/80 p-3 shadow-sm ring-1 ring-gray-950/5 dark:border-gray-500 dark:bg-gray-900/60 dark:ring-white/10') }}
>
    <header class="text-xs text-gray-600 dark:text-gray-300">
        <p class="flex flex-wrap items-center gap-1 font-semibold text-gray-800 dark:text-gray-100">
            <span>{{ $title }}</span>
            {{ $meta ?? '' }}
        </p>
        {{ $summary ?? '' }}
    </header>

    {{ $slot }}
</article>
