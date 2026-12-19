@php
    /** @var \App\Models\Message $message */
    /** @var bool $team */
    $team = $team ?? false;
    $url = $message->hasMedia() ? route('media.show', $message) : null;
    $error = $message->meta['error'] ?? null;
    $pendingNotice = $error ? 'não foi possível baixar' : 'recebendo…';
@endphp

@switch($message->kind)
    @case(\App\Enums\MessageKind::Audio)
        @if ($url)
            @include('livewire.chat.audio-player', ['url' => $url])
        @endif
        @unless ($team)
            <p @class(['whitespace-pre-line break-words', 'italic text-gray-500 dark:text-gray-400' => $message->transcriptionStatus() !== \App\Models\Message::TRANSCRIPTION_DONE])>{{ $message->body }}</p>
        @endunless
        @break

    @case(\App\Enums\MessageKind::Image)
        @if ($url)
            <a href="{{ $url }}" target="_blank" rel="noopener" class="block">
                <img src="{{ $url }}" alt="{{ $team ? 'Imagem enviada pela equipe' : 'Imagem enviada pelo cliente' }}" loading="lazy" class="mb-1 max-h-72 max-w-full rounded-lg" />
            </a>
            @if ($message->meta['caption'] ?? null)
                <p class="whitespace-pre-line break-words">{{ $message->meta['caption'] }}</p>
            @endif
        @else
            <p class="italic text-gray-500 dark:text-gray-400">{{ $message->body }} · {{ $pendingNotice }}</p>
        @endif
        @break

    @case(\App\Enums\MessageKind::Document)
        @if ($url && $message->media_mime === 'application/pdf' && ! ($archived ?? false))
            {{-- The first page above the name, all of it the link that opens the PDF. Drawn by
                 window.laraPdf only when it comes into view, as a background (never an <img>); the
                 host is left alone by Livewire's redraws. Without the script or on a failure the icon stays. --}}
            <a href="{{ $url }}" target="_blank" rel="noopener" class="block font-medium">
                <div
                    data-pdf-preview
                    wire:ignore
                    data-src="{{ route('media.preview', $message) }}"
                    x-data="{
                        drawn: false,
                        draw(src) {
                            if (! window.laraPdf) return
                            window.laraPdf.thumbnail(src, { width: 224 })
                                .then((thumb) => {
                                    this.$refs.thumb.style.backgroundImage = 'url(' + thumb.url + ')'
                                    this.drawn = true
                                })
                                .catch(() => {})
                        },
                    }"
                    x-intersect.once="draw($el.dataset.src)"
                    class="relative mb-1 flex aspect-[4/3] w-56 max-w-full items-center justify-center overflow-hidden rounded-lg bg-gray-100 text-gray-400 ring-1 ring-gray-950/5 dark:bg-white/10 dark:text-gray-500 dark:ring-white/10"
                >
                    <x-filament::icon icon="heroicon-o-document-text" class="size-10" x-show="! drawn" />
                    <div x-ref="thumb" x-show="drawn" x-cloak class="absolute inset-0 bg-white bg-cover bg-top" aria-hidden="true"></div>
                </div>
                <span class="flex min-h-11 items-center gap-1 underline lg:min-h-0">
                    <x-filament::icon icon="heroicon-m-document" class="size-4 shrink-0" />
                    <span class="min-w-0 break-all">{{ $message->meta['filename'] ?? 'Documento' }}</span>
                </span>
            </a>
            @if (($message->meta['caption'] ?? null) && $message->meta['caption'] !== ($message->meta['filename'] ?? null))
                <p class="mt-1 whitespace-pre-line break-words">{{ $message->meta['caption'] }}</p>
            @endif
        @elseif ($url)
            <a href="{{ $url }}" target="_blank" rel="noopener" class="flex min-h-11 items-center gap-1 font-medium underline lg:min-h-0">
                <x-filament::icon icon="heroicon-m-document" class="size-4 shrink-0" />
                <span class="min-w-0 break-all">{{ $message->meta['filename'] ?? 'Documento' }}</span>
            </a>
            @if (($message->meta['caption'] ?? null) && $message->meta['caption'] !== ($message->meta['filename'] ?? null))
                <p class="mt-1 whitespace-pre-line break-words">{{ $message->meta['caption'] }}</p>
            @endif
        @else
            <p class="italic text-gray-500 dark:text-gray-400">{{ $message->body }} · {{ $pendingNotice }}</p>
        @endif
        @break

    @case(\App\Enums\MessageKind::Contacts)
        {{-- The history keeps the compact line of text (`$archived`); the cards are for the current conversation. --}}
        @if ($archived ?? false)
            <p class="whitespace-pre-line break-words">{{ $message->body }}</p>
        @else
            @include('livewire.chat.contact-cards', ['message' => $message])
        @endif
        @break

    @default
        <p class="whitespace-pre-line break-words">{{ $message->body }}</p>
@endswitch
