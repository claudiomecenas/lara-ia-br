@php
    /** @var \Illuminate\Support\Collection<int, \App\Models\Stage> $stages */
@endphp
{{-- One sheet for the whole board, opened by any card's menu button with that card's data: the touch-friendly
     way to change stage. A bottom sheet on phones, a small dialog on desktop. --}}
<div
    data-move-sheet
    x-cloak
    x-show="move.open"
    x-transition.opacity
    x-on:keydown.escape.window="move.open = false"
    x-on:click.self="move.open = false"
    class="fixed inset-0 z-50 flex items-end justify-center bg-gray-950/50 lg:items-center"
>
    <div
        role="dialog"
        aria-modal="true"
        x-bind:aria-label="'Mover ' + move.name + ' para outra etapa'"
        x-trap.noscroll="move.open"
        class="max-h-[80dvh] w-full overflow-y-auto rounded-t-2xl bg-white p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] shadow-xl lg:max-w-sm lg:rounded-2xl dark:bg-gray-900"
    >
        <p class="truncate px-2 pb-2 pt-1 text-sm font-semibold text-gray-950 dark:text-white">Mover <span x-text="move.name"></span> para…</p>
        @foreach ($stages as $target)
            <button
                type="button"
                wire:key="move-target-{{ $target->id }}"
                data-move-target="{{ $target->id }}"
                x-show="move.from !== {{ $target->id }}"
                x-on:click="move.open = false; $wire.moveConversationToStage(move.id, {{ $target->id }})"
                class="flex min-h-12 w-full items-center gap-3 rounded-lg px-3 text-left text-sm text-gray-950 hover:bg-gray-100 dark:text-white dark:hover:bg-white/10"
            >
                <span class="size-3 shrink-0 rounded-full" style="background-color: {{ $target->color }}"></span>
                <span class="truncate">{{ $target->name }}</span>
            </button>
        @endforeach
        <button
            type="button"
            x-on:click="move.open = false"
            class="mt-1 flex min-h-12 w-full items-center justify-center rounded-lg px-3 text-sm font-medium text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-white/10"
        >
            Cancelar
        </button>
    </div>
</div>
