<div>
    @if ($count > 0)
        <div data-email-alerts x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false" class="relative">
            <button
                type="button"
                x-on:click="open = ! open"
                title="E-mails a conferir"
                class="flex items-center gap-1 text-danger-600 hover:text-danger-700 dark:text-danger-400 dark:hover:text-danger-300"
            >
                <x-filament::icon icon="heroicon-o-envelope" class="size-6" />
                <x-filament::badge color="danger" size="sm">{{ $count }}</x-filament::badge>
            </button>

            <div
                x-cloak
                x-show="open"
                x-transition
                class="fixed inset-x-4 top-[calc(var(--topbar-height,4rem)+0.25rem)] z-50 rounded-lg lg:absolute lg:inset-x-auto lg:end-0 lg:top-full lg:mt-2 lg:w-80 bg-white p-2 shadow-lg ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"
            >
                <p class="px-2 py-1 text-xs font-medium text-gray-500 dark:text-gray-400">E-mails a conferir</p>
                <ul class="max-h-80 overflow-y-auto">
                    @foreach ($items as $item)
                        <li>
                            <a href="{{ $item['url'] }}" class="flex min-h-11 flex-col justify-center rounded-md px-2 py-1 text-sm hover:bg-gray-50 dark:hover:bg-white/5">
                                <span class="font-medium text-gray-950 dark:text-white">{{ $item['name'] }}</span>
                                <span class="break-all text-xs text-gray-700 dark:text-gray-300">{{ $item['email'] }}</span>
                                <span class="text-xs text-gray-500 dark:text-gray-400">{{ $item['reason'] }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                @if ($more > 0)
                    <p class="px-2 py-2 text-xs text-gray-500 dark:text-gray-400">e mais {{ $more }}</p>
                @endif
            </div>
        </div>
    @endif
</div>
