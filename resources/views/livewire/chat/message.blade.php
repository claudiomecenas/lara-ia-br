@php
    /** @var \App\Models\Message $message */
    $time = \App\Support\LocalTime::format($message->created_at, 'H:i');
    // Messages of past conversations (history) are compact and muted, so they never compete with the current one.
    $archived = $archived ?? false;
    // Where the bubble stands in a run of the same author (`App\Support\MessageGroups`): the name shows on the
    // first one, the gaps inside the run are tight and its inner corners less round. Without it, a run of one.
    $group = $group ?? ['first' => true, 'last' => true];
    $first = $archived || $group['first'];
    $last = $archived || $group['last'];
    $mediaKind = in_array($message->kind, [\App\Enums\MessageKind::Image, \App\Enums\MessageKind::Document, \App\Enums\MessageKind::Audio, \App\Enums\MessageKind::Contacts], true);
    $hasMedia = $mediaKind && $message->hasMedia();
    // The reply arrow: only where the thread says the full field is on screen (`canReply`), never in the history.
    $replyable = ($canReply ?? false) && ! $archived && $message->isQuotable();
@endphp

@switch($message->type)
    @case(\App\Enums\MessageType::Event)
        <div @class(['flex justify-center', 'py-1' => ! $archived]) @if ($archived) data-archived-message @endif>
            <span @class([
                'text-xs',
                'text-center text-gray-500 dark:text-gray-400' => ! $archived,
                'rounded-full bg-gray-100 px-3 py-1 text-gray-500 dark:bg-white/5 dark:text-gray-400' => $archived,
            ])>
                {{ $message->body }} · {{ $time }}
            </span>
        </div>
        @break

    @case(\App\Enums\MessageType::Note)
        @php($look = $message->noteLook() ?? 'ai')
        @php($noteTitle = match ($look) {
            'transfer' => 'Nota da transferência',
            'email_alert' => 'Alerta de e-mail',
            'phone_alert' => 'Alerta de telefone',
            default => 'Nota interna',
        }.' · '.($message->sender_name ?? 'Equipe'))
        @if ($archived)
            <div @class([
                'rounded-lg border border-l-4 border-gray-200 bg-gray-50 p-3 text-xs text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300',
                'border-l-yellow-400 dark:border-l-yellow-500' => $look === 'team',
                'border-l-blue-400 dark:border-l-blue-500' => $look === 'transfer',
                'border-l-red-400 dark:border-l-red-500' => in_array($look, ['email_alert', 'phone_alert'], true),
                'border-l-amber-300 dark:border-l-amber-400' => $look === 'ai',
            ]) data-note="{{ $look }}" data-archived-message>
                <p class="mb-1 text-xs font-semibold uppercase tracking-wide">{{ $noteTitle }}</p>
                <p class="whitespace-pre-line break-words">{{ $message->body }}</p>
                <p class="mt-1 text-right text-[11px] opacity-70">{{ $time }}</p>
            </div>
        @else
            {{-- A compact card in the middle, in a light tone per look: team yellow, transfer blue, the AI's amber. --}}
            <div class="flex justify-center py-1.5" data-note="{{ $look }}">
                <div @class([
                    'flex max-w-full items-start gap-2 rounded-xl border px-3 py-1.5 text-sm lg:max-w-[75%]',
                    'border-yellow-300 bg-yellow-50 text-yellow-950 dark:border-yellow-700/60 dark:bg-yellow-950/40 dark:text-yellow-100' => $look === 'team',
                    'border-blue-200 bg-blue-50 text-blue-950 dark:border-blue-800/60 dark:bg-blue-950/40 dark:text-blue-100' => $look === 'transfer',
                    'border-red-200 bg-red-50 text-red-950 dark:border-red-800/60 dark:bg-red-950/40 dark:text-red-100' => in_array($look, ['email_alert', 'phone_alert'], true),
                    'border-amber-200 bg-amber-50 text-amber-950 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-100' => $look === 'ai',
                ])>
                    <x-filament::icon icon="heroicon-m-pencil-square" class="mt-0.5 size-4 shrink-0 opacity-70" />
                    <p class="min-w-0 whitespace-pre-line break-words [overflow-wrap:anywhere]"><span class="font-semibold">{{ $noteTitle }}</span> — {{ $message->body }}<span class="ml-2 whitespace-nowrap text-[11px] opacity-70">{{ $time }}</span></p>
                </div>
            </div>
        @endif
        @break

    @case(\App\Enums\MessageType::Inbound)
        <div
            @class(['flex justify-start', 'group items-center gap-1' => $replyable, 'mt-2' => ! $archived && $first, 'mt-0.5' => ! $archived && ! $first])
            @if ($archived) data-archived-message @endif
            @if (! $archived && $first) data-group-start @endif
            @if ($replyable) x-data="{ showReply: false }" x-on:click.outside="showReply = false" @endif
        >
            <div
                @unless ($archived) id="message-{{ $message->id }}" @endunless
                @if ($replyable) x-on:click="window.matchMedia('(min-width: 1024px)').matches || (showReply = ! showReply)" @endif
                @class([
                'max-w-[85%] lg:max-w-[75%] break-words [overflow-wrap:anywhere]',
                'rounded-2xl bg-white px-3 py-1.5 text-sm text-gray-950 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-800 dark:text-white dark:ring-white/10' => ! $archived,
                'rounded-tl-md' => ! $archived && ! $first,
                'rounded-bl-md' => ! $archived && ! $last,
                'rounded-2xl rounded-tl-sm bg-gray-50 px-2.5 py-1.5 text-xs text-gray-600 ring-1 ring-gray-200 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10' => $archived,
            ])>
                @include('livewire.chat.reply-quote')
                @if ($archived || $mediaKind)
                    @include('livewire.chat.inbound-body', ['message' => $message])
                @else
                    <p class="inline whitespace-pre-line">{{ $message->body }}</p>
                @endif
                @if ($archived || $mediaKind)
                    <p class="mt-1 text-right text-[11px] text-gray-500">{{ $time }}</p>
                @else
                    {{-- The time sits in the corner, on the last line of the text when it fits. --}}
                    <span class="float-right -mb-1 ml-3 mt-1 text-[11px] leading-4 text-gray-500 dark:text-gray-400">{{ $time }}</span>
                @endif
            </div>
            @if ($replyable)
                @include('livewire.chat.reply-button')
            @endif
        </div>
        @break

    @default
        <div
            @class(['flex justify-end', 'group items-center gap-1' => $replyable, 'mt-2' => ! $archived && $first, 'mt-0.5' => ! $archived && ! $first])
            @if ($archived) data-archived-message @endif
            @if (! $archived && $first) data-group-start @endif
            @if ($replyable) x-data="{ showReply: false }" x-on:click.outside="showReply = false" @endif
        >
            @if ($replyable)
                @include('livewire.chat.reply-button')
            @endif
            <div
                @unless ($archived) id="message-{{ $message->id }}" @endunless
                @if ($replyable) x-on:click="window.matchMedia('(min-width: 1024px)').matches || (showReply = ! showReply)" @endif
                @class([
                'max-w-[85%] lg:max-w-[75%] break-words [overflow-wrap:anywhere]',
                'rounded-2xl bg-emerald-50 px-3 py-1.5 text-sm text-gray-950 ring-1 ring-emerald-200 dark:bg-emerald-950 dark:text-white dark:ring-emerald-900' => ! $archived,
                'rounded-tr-md' => ! $archived && ! $first,
                'rounded-br-md' => ! $archived && ! $last,
                'rounded-2xl rounded-tr-sm bg-gray-100 px-2.5 py-1.5 text-xs text-gray-600 ring-1 ring-gray-200 dark:bg-white/10 dark:text-gray-300 dark:ring-white/10' => $archived,
            ])>
                @if ($first)
                    <p @class([
                        'mb-0.5 flex items-center gap-1 text-xs font-semibold',
                        'text-emerald-800 dark:text-emerald-300' => ! $archived,
                        'text-gray-700 dark:text-gray-200' => $archived,
                    ])>
                        {{ $message->sender_name }}
                        @if ($message->type === \App\Enums\MessageType::Ai)
                            <x-filament::badge size="xs" :color="$archived ? 'gray' : 'info'">IA</x-filament::badge>
                        @endif
                    </p>
                @endif
                @include('livewire.chat.reply-quote')
                @if ($hasMedia)
                    @include('livewire.chat.media-body', ['message' => $message, 'team' => true])
                @else
                    <p @class(['whitespace-pre-line', 'inline' => ! $archived])>{{ $message->body }}</p>
                @endif
                @if ($archived || $hasMedia)
                    <p class="mt-1 flex items-center justify-end gap-1 text-right text-[11px] text-gray-500">
                        <span>{{ $time }}</span>
                        @unless ($archived)
                            <x-chat.delivery-status :message="$message" :whatsapp-off="$whatsappOff ?? false" />
                        @endunless
                    </p>
                @else
                    {{-- Time and delivery ticks in the corner, on the last line of the text when it fits. --}}
                    <span class="float-right -mb-1 ml-3 mt-1 inline-flex items-center gap-1 text-[11px] leading-4 text-gray-500 dark:text-gray-400">
                        <span>{{ $time }}</span>
                        <x-chat.delivery-status :message="$message" :whatsapp-off="$whatsappOff ?? false" />
                    </span>
                @endif
            </div>
        </div>
        @if (! $archived && ($message->isDeliveryFailed() || $message->isDeliveryStuck()))
            <div class="mt-1 flex flex-wrap items-center justify-end gap-x-2 gap-y-1 text-xs text-danger-600 dark:text-danger-400" data-delivery-error>
                <span>{{ $message->isDeliveryStuck() ? 'Ainda não saiu' : ($message->delivery_error ?? 'A mensagem não foi enviada') }}</span>
                @if ($canRetry ?? false)
                    <button type="button" wire:click="retryDelivery({{ $message->id }})" wire:loading.attr="disabled" class="inline-flex min-h-11 items-center rounded-md px-2 font-semibold underline lg:min-h-0">
                        Tentar de novo
                    </button>
                @endif
            </div>
        @endif
@endswitch
