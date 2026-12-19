@props(['filled' => false])
{{-- A pushpin of our own: Heroicons has none. Outline when loose, solid when pinned. --}}
<svg
    {{ $attributes->class(['shrink-0']) }}
    xmlns="http://www.w3.org/2000/svg"
    viewBox="0 0 24 24"
    fill="{{ $filled ? 'currentColor' : 'none' }}"
    stroke="currentColor"
    stroke-width="1.6"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
>
    <g transform="rotate(35 12 12)">
        <path d="M9 3.5h6l-.9 5.6 3.4 3.4v1.5H6.5v-1.5l3.4-3.4L9 3.5Z" />
        <path d="M12 14v6.5" fill="none" />
    </g>
</svg>
