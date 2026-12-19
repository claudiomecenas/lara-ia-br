@php
    /** @var \App\Models\Message $message */
    // `meta.contacts` is read defensively: old messages or a broken payload may leave it missing or not a list.
    $rawContacts = $message->meta['contacts'] ?? null;
    $cards = [];

    foreach (is_array($rawContacts) ? $rawContacts : [] as $raw) {
        if (! is_array($raw)) {
            continue;
        }

        $text = fn (mixed $value): ?string => is_string($value) && trim($value) !== '' ? trim($value) : null;
        $phones = [];

        foreach (is_array($raw['phones'] ?? null) ? $raw['phones'] : [] as $phone) {
            if (is_array($phone) && ($number = $text($phone['phone'] ?? null)) !== null) {
                $phones[] = [
                    'show' => \App\Support\SharedContacts::displayPhone($number),
                    'copy' => \App\Support\SharedContacts::copyValue($number),
                    'label' => $text($phone['label'] ?? null),
                ];
            }
        }

        $emails = [];

        foreach (is_array($raw['emails'] ?? null) ? $raw['emails'] : [] as $email) {
            if (($address = $text($email)) !== null) {
                $emails[] = $address;
            }
        }

        $cards[] = [
            'name' => $text($raw['name'] ?? null) ?? \App\Support\SharedContacts::NO_NAME,
            'organization' => $text($raw['organization'] ?? null),
            'phones' => $phones,
            'emails' => $emails,
        ];
    }
@endphp

@if ($cards === [])
    <p class="whitespace-pre-line break-words">{{ $message->body }}</p>
@else
    <div class="flex flex-col gap-2">
        @foreach ($cards as $card)
            <div class="min-w-56 rounded-xl border border-gray-200 bg-gray-50 p-2 dark:border-white/10 dark:bg-white/5" data-contact-card>
                <div class="flex items-center gap-2">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-gray-200 text-gray-500 dark:bg-white/10 dark:text-gray-300">
                        <x-filament::icon icon="heroicon-m-user" class="size-5" />
                    </span>
                    <div class="min-w-0">
                        <p class="break-words font-semibold">{{ $card['name'] }}</p>
                        @if ($card['organization'])
                            <p class="break-words text-xs text-gray-500 dark:text-gray-400">{{ $card['organization'] }}</p>
                        @endif
                    </div>
                </div>
                @if ($card['phones'] !== [] || $card['emails'] !== [])
                    <ul class="mt-2 divide-y divide-gray-200 border-t border-gray-200 dark:divide-white/10 dark:border-white/10">
                        @foreach ($card['phones'] as $phone)
                            <li class="flex items-center gap-2 py-0.5">
                                <span class="min-w-0 flex-1 break-words">{{ $phone['show'] }}@if ($phone['label']) <span class="ml-1 text-xs text-gray-500 dark:text-gray-400">{{ $phone['label'] }}</span>@endif</span>
                                @include('livewire.chat.contact-copy-button', ['value' => $phone['copy']])
                            </li>
                        @endforeach
                        @foreach ($card['emails'] as $email)
                            <li class="flex items-center gap-2 py-0.5">
                                <span class="min-w-0 flex-1 break-all">{{ $email }}</span>
                                @include('livewire.chat.contact-copy-button', ['value' => $email])
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endforeach
    </div>
@endif
