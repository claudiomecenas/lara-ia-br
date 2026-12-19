@php
    /** @var \App\Models\Conversation $conversation */
    $name = $conversation->contact->name;
    $pinnedBy = $conversation->pinnedBy?->name;
    $state = match (true) {
        ! $conversation->isPinned() => 'off',
        auth()->user()?->can('unpin', $conversation) === true => 'mine',
        default => 'other',
    };
    $label = match ($state) {
        'off' => "Fixar {$name}",
        'mine' => "Desafixar {$name}".($pinnedBy !== null && $conversation->pinned_by_user_id !== auth()->id() ? " (fixada por {$pinnedBy})" : ''),
        'other' => 'Fixada'.($pinnedBy !== null ? " por {$pinnedBy}" : ''),
    };
@endphp
{{-- Pinned for the whole team; only who pinned takes it off. Like the ⋮: no drag, no link under it. --}}
@if ($state === 'other')
    <button
        type="button"
        data-pin="other" data-pin-card="{{ $conversation->id }}"
        aria-label="{{ $label }}"
        title="{{ $label }}"
        wire:click="showPinOwner({{ $conversation->id }})"
        class="pointer-events-auto flex size-11 items-center justify-center rounded-lg text-amber-600 focus-visible:ring-2 focus-visible:ring-primary-600 dark:text-amber-400"
    >
        <x-icons.pin filled class="size-5" />
    </button>
@else
    <button
        type="button"
        data-pin="{{ $state }}" data-pin-card="{{ $conversation->id }}"
        aria-label="{{ $label }}"
        title="{{ $label }}"
        wire:click="togglePin({{ $conversation->id }}, {{ $state === 'off' ? 'true' : 'false' }})"
        wire:loading.attr="disabled"
        wire:target="togglePin"
        @class([
            'pointer-events-auto flex size-11 items-center justify-center rounded-lg focus-visible:ring-2 focus-visible:ring-primary-600 hover:bg-gray-950/5 dark:hover:bg-white/5',
            'text-gray-400 hover:text-gray-700 dark:text-gray-500 dark:hover:text-gray-200' => $state === 'off',
            'text-amber-600 hover:text-amber-700 dark:text-amber-400 dark:hover:text-amber-300' => $state === 'mine',
        ])
    >
        <x-icons.pin :filled="$state === 'mine'" class="size-5" />
    </button>
@endif
