@php
    /** @var \App\Models\Simulation $simulation */
    $simulation = $getRecord();
    // Team notes show; the Bela's own notes are in the "Nota da Bela" field.
    $messages = $simulation->conversation->messages()
        ->orderBy('id')
        ->get()
        ->reject(fn ($message) => $message->type === \App\Enums\MessageType::Note && ! $message->isTeamNote());
@endphp

<div class="space-y-2 rounded-lg bg-gray-50 p-4 dark:bg-gray-950/40">
    @forelse ($messages as $message)
        @include('livewire.simulator.message', ['message' => $message])
    @empty
        <p class="text-sm text-gray-500">Nenhuma mensagem.</p>
    @endforelse
</div>
