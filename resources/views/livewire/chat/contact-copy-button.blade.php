{{-- Copies in the browser only: nothing goes to the server. The value travels in data-copy, never in the script. --}}
<button
    type="button"
    data-copy="{{ $value }}"
    aria-label="Copiar {{ $value }}"
    x-data="{ copied: false, timer: null }"
    x-on:click.stop="
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText($el.dataset.copy).then(() => {
                copied = true
                clearTimeout(timer)
                timer = setTimeout(() => copied = false, 1500)
            }).catch(() => {})
        }
    "
    class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center gap-1 rounded-md text-xs text-gray-500 hover:bg-gray-200 hover:text-gray-800 lg:min-h-0 lg:min-w-0 lg:p-1 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-white"
>
    <span x-show="copied" x-cloak>Copiado</span>
    <x-filament::icon x-show="! copied" icon="heroicon-m-clipboard-document" class="size-4" />
</button>
