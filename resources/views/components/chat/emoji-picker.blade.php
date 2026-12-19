@props([
    'recordable' => false,
    'buttonClass' => '',
])

{{-- The smiley of the Chat's message field and its emoji panel, desktop only (phones have the emoji
     keyboard). It lives inside the field row of `x-chat.composer` and leans on its scopes: `$refs.field`
     is the textarea, `$wire.body` its text. The picker itself is the `emoji-picker-element` web component,
     built by `window.laraEmoji` (resources/js/chat-emoji.js) the first time the panel opens; the strip of
     recent emojis is ours and the person's own (`recentEmojis`/`recordEmojiUse` of the thread).
     `recordable` says the outer scope has `recording` (the full field): nothing here may name it otherwise.
     The root has no box (`contents`), so the click outside is watched by the panel, and the smiley
     stops its own click from counting as one. As in the composer, no double quote may appear inside
     the x-data block. --}}
<div
    data-emoji-root
    class="contents"
    x-data="{
        emojiOpen: false,
        recents: [],
        toggleEmoji() {
            if (this.emojiOpen) {
                this.closeEmoji()

                return
            }

            this.emojiOpen = true
            this.$dispatch('chat-panel-opened', 'emoji')
            this.loadRecents()
            // A failed download leaves the panel with the recents; the next opening tries again.
            window.laraEmoji?.mount(this.$refs.emojiHost, (emoji) => this.pick(emoji)).catch(() => {})
        },
        closeEmoji() {
            this.emojiOpen = false
        },
        async loadRecents() {
            // Asked again on every opening: a pick made in another tab or computer shows up.
            try {
                const list = await this.$wire.recentEmojis()

                if (Array.isArray(list)) this.recents = list
            } catch (error) {
                // The strip already on screen stays.
            }
        },
        pick(emoji) {
            const field = this.$refs.field

            if (! field || ! window.laraEmoji) return

            const spliced = window.laraEmoji.splice(field.value, field.selectionStart, field.selectionEnd, emoji)
            const place = () => {
                field.focus()
                field.setSelectionRange(spliced.caret, spliced.caret)
            }

            // The emoji is in the field before anything goes to the server.
            field.value = spliced.value
            this.$wire.body = spliced.value
            place()
            this.$nextTick(place)

            this.recents = [emoji, ...this.recents.filter((used) => used !== emoji)].slice(0, 16)
            // Remembering it runs behind and never fails in front of the person.
            Promise.resolve(this.$wire.recordEmojiUse(emoji)).catch(() => {})
        },
    }"
    x-on:keydown.escape.window="closeEmoji()"
    x-on:submit.window="closeEmoji()"
    x-on:chat-panel-opened.window="if ($event.detail !== 'emoji') closeEmoji()"
    @if ($recordable) x-effect="if (recording) closeEmoji()" @endif
>
    <button
        type="button"
        data-emoji-toggle
        aria-label="Emojis"
        title="Emojis"
        aria-haspopup="dialog"
        x-bind:aria-expanded="emojiOpen ? 'true' : 'false'"
        @if ($recordable) x-show="! recording" @endif
        x-on:click.stop="toggleEmoji()"
        x-bind:class="emojiOpen ? 'bg-primary-50 text-primary-600 dark:bg-primary-500/10 dark:text-primary-400' : 'text-gray-500 hover:bg-gray-100 hover:text-gray-700 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-gray-200'"
        @class(['hidden size-8 shrink-0 items-center justify-center rounded-full transition focus-visible:ring-2 focus-visible:ring-primary-600 lg:flex', $buttonClass])
    >
        <x-filament::icon icon="heroicon-m-face-smile" class="size-5" />
    </button>

    <div
        data-emoji-panel
        x-show="emojiOpen"
        x-cloak
        x-on:click.outside="closeEmoji()"
        role="dialog"
        aria-label="Emojis"
        class="absolute bottom-full left-3 z-20 mb-1 hidden flex-col overflow-hidden rounded-xl bg-white shadow-lg ring-1 ring-gray-950/10 lg:flex dark:bg-gray-900 dark:ring-white/20"
    >
        <div data-emoji-recents x-show="recents.length > 0" class="border-b border-gray-200 px-2 pt-2 pb-1 dark:border-white/10">
            <p class="px-1 pb-1 text-xs font-medium text-gray-500 dark:text-gray-400">Recentes</p>
            <div class="grid grid-cols-8">
                <template x-for="emoji in recents" x-bind:key="emoji">
                    <button
                        type="button"
                        x-text="emoji"
                        x-bind:aria-label="emoji"
                        x-on:click="pick(emoji)"
                        class="flex size-[2.375rem] items-center justify-center rounded-md text-[1.375rem] leading-none transition hover:bg-gray-100 focus-visible:ring-2 focus-visible:ring-primary-600 dark:hover:bg-white/10"
                    ></button>
                </template>
            </div>
        </div>
        {{-- The picker goes into a shadow tree of this host (see chat-emoji.js), where its look is set too. --}}
        <div wire:ignore data-emoji-host x-ref="emojiHost"></div>
    </div>
</div>
