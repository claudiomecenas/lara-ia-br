<div class="space-y-3">
    @if ($this->messages->hasPages())
        <div>{{ $this->messages->links() }}</div>
    @endif

    <div class="space-y-2">
        @php($shownDay = null)
        @forelse ($this->messages as $message)
            @php($day = \App\Support\LocalTime::format($message->created_at, 'd/m/Y'))
            <div wire:key="legacy-message-{{ $message->id }}">
                @if ($day !== $shownDay)
                    @php($shownDay = $day)
                    <p class="my-2 text-center text-[11px] font-medium text-gray-500 dark:text-gray-400">{{ $day }}</p>
                @endif
                @include('livewire.chat.message', ['message' => $message, 'archived' => true])
            </div>
        @empty
            <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">Sem mensagens</p>
        @endforelse
    </div>

    @if ($this->messages->hasPages())
        <div>{{ $this->messages->links() }}</div>
    @endif
</div>
