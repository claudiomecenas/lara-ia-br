<div>
    @if ($count > 0)
        <a
            href="{{ $chatUrl }}"
            title="Conversas fechadas pela {{ $aiName }} sem revisão"
            class="flex items-center gap-1 text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200"
        >
            <x-filament::icon icon="heroicon-o-bell-alert" class="size-6" />
            <x-filament::badge color="danger" size="sm">{{ $count }}</x-filament::badge>
        </a>
    @endif
</div>
