{{-- Phones only (below lg). Hidden by the theme while a conversation is open in the Chat, so the message
     field sits next to the keyboard. --}}
<nav
    data-mobile-nav
    aria-label="Navegação principal"
    x-data
    x-show="! $store.sidebar.isOpen"
    class="fixed inset-x-0 bottom-0 z-20 flex border-t border-gray-200 bg-white pb-[env(safe-area-inset-bottom)] lg:hidden dark:border-white/10 dark:bg-gray-900"
>
    @foreach ($items as $item)
        @php($isCurrent = $current === $item['key'])
        <a
            href="{{ $item['url'] }}"
            @if ($isCurrent) aria-current="page" data-mobile-nav-current="{{ $item['key'] }}" @endif
            @class([
                'relative flex h-14 min-w-0 flex-1 flex-col items-center justify-center gap-0.5 text-[11px] font-medium',
                'text-primary-600 dark:text-primary-400' => $isCurrent,
                'text-gray-600 dark:text-gray-300' => ! $isCurrent,
            ])
        >
            <span class="relative">
                <x-filament::icon :icon="$item['icon']" class="size-6" />
                @if ($item['key'] === 'chat' && $this->pendingCount > 0)
                    <span
                        data-mobile-nav-pending="{{ $this->pendingCount }}"
                        class="absolute -right-3 -top-1.5 flex h-4.5 min-w-4.5 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-semibold leading-none text-white ring-2 ring-white dark:ring-gray-900"
                    >
                        {{ $this->pendingCount > 99 ? '99+' : $this->pendingCount }}
                        <span class="sr-only">conversas pendentes</span>
                    </span>
                @endif
            </span>
            <span class="truncate">{{ $item['label'] }}</span>
        </a>
    @endforeach

    <button
        type="button"
        x-on:click="$store.sidebar.open()"
        aria-controls="fi-main-sidebar"
        class="flex h-14 min-w-0 flex-1 flex-col items-center justify-center gap-0.5 text-[11px] font-medium text-gray-600 dark:text-gray-300"
    >
        <x-filament::icon icon="heroicon-o-bars-3" class="size-6" />
        <span class="truncate">Mais</span>
    </button>
</nav>
