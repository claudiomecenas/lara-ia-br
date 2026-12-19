{{-- Player do áudio no balão, como na aba WhatsApp do AppTransfer: toque para ouvir, um por vez. --}}
<div
    x-data="{
        playing: false,
        current: 0,
        total: 0,
        onOther: null,
        init() {
            const a = this.$refs.audio;
            a.addEventListener('timeupdate', () => { this.current = a.currentTime || 0; });
            a.addEventListener('loadedmetadata', () => { if (isFinite(a.duration) && a.duration > 0) { this.total = a.duration; } });
            a.addEventListener('play', () => { this.playing = true; });
            a.addEventListener('pause', () => { this.playing = false; });
            a.addEventListener('ended', () => { this.playing = false; this.current = 0; });
            this.onOther = (e) => { if (e.detail !== a && ! a.paused) { a.pause(); } };
            document.addEventListener('chat-audio-play', this.onOther);
        },
        destroy() { if (this.onOther) { document.removeEventListener('chat-audio-play', this.onOther); } },
        toggle() {
            const a = this.$refs.audio;
            if (! a.paused) { a.pause(); return; }
            document.dispatchEvent(new CustomEvent('chat-audio-play', { detail: a }));
            const played = a.play();
            if (played && typeof played.catch === 'function') { played.catch(() => {}); }
        },
        progress() { return this.total > 0 ? Math.min(100, (this.current / this.total) * 100) : 0; },
        label() {
            const s = Math.max(0, Math.floor(this.playing || this.current > 0 ? this.current : this.total));
            return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
        },
    }"
    class="mb-1 flex min-w-[200px] max-w-full items-center gap-2.5"
>
    <audio x-ref="audio" preload="metadata" src="{{ $url }}"></audio>
    <button
        type="button"
        x-on:click="toggle()"
        aria-label="Ouvir"
        x-bind:aria-label="playing ? 'Pausar' : 'Ouvir'"
        class="flex size-11 shrink-0 items-center justify-center rounded-full bg-primary-600 text-white transition hover:bg-primary-500 active:scale-90 lg:size-9"
    >
        <svg x-show="! playing" class="ml-0.5 size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M4.5 5.653c0-1.427 1.529-2.33 2.779-1.643l11.54 6.347c1.295.712 1.295 2.573 0 3.286L7.28 19.99c-1.25.687-2.779-.217-2.779-1.643V5.653Z" /></svg>
        <svg x-show="playing" x-cloak class="size-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6.75 5.25a.75.75 0 0 1 .75-.75H9a.75.75 0 0 1 .75.75v13.5a.75.75 0 0 1-.75.75H7.5a.75.75 0 0 1-.75-.75V5.25Zm7.5 0A.75.75 0 0 1 15 4.5h1.5a.75.75 0 0 1 .75.75v13.5a.75.75 0 0 1-.75.75H15a.75.75 0 0 1-.75-.75V5.25Z" /></svg>
    </button>
    <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
        <div class="h-full rounded-full bg-primary-600" x-bind:style="{ width: progress() + '%' }"></div>
    </div>
    <span class="text-[11px] tabular-nums text-gray-500 dark:text-gray-400" x-text="label()">0:00</span>
</div>
