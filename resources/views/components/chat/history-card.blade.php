@props([
    // 'previous' = a closed conversation of the Lara Atende; 'legacy' = messages imported from the JetSales.
    'variant' => 'previous',
    'title' => '',
])

@php
    $legacy = $variant === 'legacy';
@endphp

<article
    data-history-variant="{{ $legacy ? 'legacy' : 'previous' }}"
    {{ $attributes->class([
        'rounded-md border-l-4 bg-white/80 p-3 shadow-sm ring-1 dark:bg-gray-900/60',
        'border-violet-500 ring-violet-200 dark:ring-violet-900/60' => $legacy,
        'border-gray-400 ring-gray-950/5 dark:border-gray-500 dark:ring-white/10' => ! $legacy,
    ]) }}
>
    <header class="text-xs text-gray-600 dark:text-gray-300">
        <p class="flex flex-wrap items-center gap-1 font-semibold text-gray-800 dark:text-gray-100">
            @if ($legacy)
                <span class="rounded bg-violet-100 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-violet-800 dark:bg-violet-900/60 dark:text-violet-200">Legado · JetSales</span>
            @endif
            <span>{{ $title }}</span>
            {{ $meta ?? '' }}
        </p>
        {{ $summary ?? '' }}
    </header>

    {{ $slot }}
</article>
