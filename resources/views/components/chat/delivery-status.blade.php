@props(['message', 'whatsappOff' => false])

@php
    /** @var \App\Models\Message $message */
    $status = $message->delivery_status;
    $isSent = in_array($message->type, [\App\Enums\MessageType::Outbound, \App\Enums\MessageType::Ai], true);
    $isTeam = $message->type === \App\Enums\MessageType::Outbound;
@endphp

{{-- Where a message of the team or of the AI is on its way to the contact: clock, one tick, two ticks, two blue ticks or an alert. --}}
@if ($isSent && $status !== null)
    <span data-delivery="{{ $status->value }}" role="img" aria-label="{{ $status->label() }}" title="{{ $status->label() }}" @class([
        'inline-flex items-center align-middle',
        'text-gray-400' => in_array($status, [\App\Enums\DeliveryStatus::Pending, \App\Enums\DeliveryStatus::Sent, \App\Enums\DeliveryStatus::Delivered], true),
        'text-sky-500' => $status === \App\Enums\DeliveryStatus::Read,
        'text-danger-600 dark:text-danger-400' => $status === \App\Enums\DeliveryStatus::Failed,
    ])>
        @switch($status)
            @case(\App\Enums\DeliveryStatus::Pending)
                <x-filament::icon icon="heroicon-m-clock" class="size-3.5" />
                @break
            @case(\App\Enums\DeliveryStatus::Sent)
                <x-filament::icon icon="heroicon-m-check" class="size-3.5" />
                @break
            @case(\App\Enums\DeliveryStatus::Failed)
                <x-filament::icon icon="heroicon-m-exclamation-circle" class="size-3.5" />
                @break
            @default
                <x-filament::icon icon="heroicon-m-check" class="size-3.5" />
                <x-filament::icon icon="heroicon-m-check" class="-ml-2 size-3.5" />
        @endswitch
    </span>
@elseif ($isTeam && $whatsappOff)
    <span data-delivery="off" class="text-[11px] text-gray-500 dark:text-gray-400">Não enviada: WhatsApp não configurado nesta empresa</span>
@endif
