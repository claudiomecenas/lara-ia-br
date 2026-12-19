@php
    /** @var \App\Models\Message $message */
    $time = \App\Support\LocalTime::format($message->created_at, 'H:i');
@endphp

{{-- Simulator bubbles: the tester writes on the right as the lead, the Bela answers on the left. --}}
@switch($message->type)
    @case(\App\Enums\MessageType::Event)
        <div class="flex justify-center">
            <span class="rounded-full bg-gray-200/70 px-3 py-1 text-xs text-gray-600 dark:bg-white/10 dark:text-gray-300">
                {{ $message->body }} · {{ $time }}
            </span>
        </div>
        @break

    @case(\App\Enums\MessageType::Note)
        @include('livewire.chat.message', ['message' => $message])
        @break

    @case(\App\Enums\MessageType::Inbound)
        <div class="flex justify-end" data-side="lead">
            <div class="max-w-[85%] lg:max-w-[75%] rounded-2xl rounded-tr-sm bg-primary-50 px-3 py-2 text-sm text-gray-950 ring-1 ring-primary-200 dark:bg-primary-950 dark:text-white dark:ring-primary-900">
                <p class="mb-0.5 text-xs font-semibold text-primary-800 dark:text-primary-300">Lead</p>
                <p class="whitespace-pre-line break-words">{{ $message->body }}</p>
                <p class="mt-1 text-right text-[11px] text-gray-500">{{ $time }}</p>
            </div>
        </div>
        @break

    @default
        <div class="flex justify-start" data-side="bela">
            <div class="max-w-[85%] lg:max-w-[75%] rounded-2xl rounded-tl-sm bg-white px-3 py-2 text-sm text-gray-950 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-800 dark:text-white dark:ring-white/10">
                <p class="mb-0.5 text-xs font-semibold text-gray-700 dark:text-gray-300">{{ $message->sender_name }}</p>
                <p class="whitespace-pre-line break-words">{{ $message->body }}</p>
                <p class="mt-1 text-right text-[11px] text-gray-500">{{ $time }}</p>
            </div>
        </div>
@endswitch
