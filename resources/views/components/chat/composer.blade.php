@props([
    'placeholder' => 'Digite uma mensagem...',
    'attachments' => false,
    'canAttach' => true,
    'notes' => false,
    'notesOnly' => false,
    'noteHint' => 'Nota interna',
    'replyLabel' => 'Responder',
    'replyLocked' => null,
    'noteMode' => false,
    'quickMessagesUrl' => null,
    'emoji' => false,
])

@php
    // `notes` offers the toggle between a message to the client and an internal note; `notesOnly` is a
    // field that writes notes and nothing else (no toggle, no files) and submits to `sendNote`.
    $notesOnly = (bool) $notesOnly;
    $notes = (bool) $notes && ! $notesOnly;
    $attachments = (bool) $attachments && ! $notesOnly;
    $noteOn = $notesOnly || ($notes && $noteMode);
    // Quick messages ride on the full field of the Chat only: the one with files and voice.
    $quick = $attachments && filled($quickMessagesUrl);
    // The smiley and its emoji panel (the Chat only, desktop only): it works in every variant of the field.
    $emoji = (bool) $emoji;
    $notePlaceholder = $noteHint.' — só a equipe vê';
    $fieldOn = 'text-yellow-950 placeholder:text-yellow-800/70 dark:text-yellow-50 dark:placeholder:text-yellow-200/60';
    $fieldOff = 'text-gray-950 placeholder:text-gray-400 dark:text-white';
    $boxOn = 'bg-yellow-50 ring-yellow-300 focus-within:ring-2 focus-within:ring-yellow-500 dark:bg-yellow-950/30 dark:ring-yellow-700';
    $boxOff = 'bg-white ring-gray-950/10 focus-within:ring-2 focus-within:ring-primary-600 dark:bg-white/5 dark:ring-white/20';
    $sendOn = 'bg-yellow-400 text-yellow-950 hover:bg-yellow-300 focus-visible:ring-yellow-600';
    $sendOff = 'bg-primary-600 text-white hover:bg-primary-500 focus-visible:ring-primary-600';
    $tabBase = 'inline-flex min-h-11 items-center gap-1.5 rounded-lg px-3 text-sm font-medium transition focus-visible:ring-2 focus-visible:ring-primary-600 lg:min-h-7 lg:px-2.5';
    $tabReplyOn = 'bg-primary-50 text-primary-700 dark:bg-primary-500/10 dark:text-primary-300';
    $tabNoteOn = 'bg-yellow-100 text-yellow-900 dark:bg-yellow-500/15 dark:text-yellow-200';
    $tabOff = 'text-gray-500 hover:bg-gray-100 hover:text-gray-700 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-gray-200';
    $tool = 'flex size-11 shrink-0 items-center justify-center rounded-lg text-gray-500 transition hover:bg-gray-100 hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-primary-600 disabled:opacity-40 disabled:hover:bg-transparent lg:size-9 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-gray-200';
@endphp

{{-- The message field shared by the Chat and the Simulator. It starts as one line and grows with the text;
     Enter sends where there is a keyboard and breaks the line on touch screens, where sending is the button.
     With `attachments` (the Chat only) it also takes files (clip, drag and drop, paste) and voice notes:
     each file goes up on its own request, the preview stays above the field, and the microphone takes the
     place of the send button while there is nothing to send, as in WhatsApp.
     Note mode (`notes`): the tabs above the field (reply / `noteHint`) turn the box yellow and what is sent
     becomes an internal note; the server decides by `noteMode`, which the field mirrors, and turns it off after
     each note. `notesOnly` (with the AI, outside the window) is born yellow and never sends to the client;
     `replyLocked` (the reason) shows the reply tab there, disabled. The `context` slot puts the conversation's
     notices on the line of the tabs.
     Quick messages (`quickMessagesUrl`, the Chat only): the bolt above the microphone opens the list of the
     team's ready texts, asked from the server each time it opens and searched in the browser; "Editar" drops the text into the field (appended to what
     is there) and the images into the files waiting, "Enviar" sends it at once through `sendQuickMessage` and leaves the field as it is.
     Emojis (`emoji`, the Chat only): the smiley next to the clip opens the emoji panel of
     `x-chat.emoji-picker`, which puts the emoji where the cursor is. One panel at a time: each one says
     `chat-panel-opened` when it opens and the other closes.
     Replies (`attachments` only): the arrow of a bubble says `chat-reply`; the strip above the field shows who
     and what is answered, the id goes to `replyingToId`, and the X or Esc drops it. --}}
<form
    @if ($notesOnly) data-note-only @else data-chat-composer @endif
    @if ($notes || $notesOnly)
        data-note-mode="{{ $noteOn ? 'on' : 'off' }}"
        x-bind:data-note-mode="noteMode ? 'on' : 'off'"
    @endif
    @if ($attachments)
        x-data="{
            noteMode: @if ($notes) $wire.entangle('noteMode') @else false @endif,
            canAttach: @js((bool) $canAttach),
            maxFiles: 10,
            maxBytes: 10 * 1024 * 1024,
            maxSeconds: 15 * 60,
            types: ['image/jpeg', 'image/png', 'application/pdf'],
            items: [],
            sequence: 0,
            uploading: false,
            sending: false,
            starting: false,
            recording: false,
            seconds: 0,
            timer: null,
            destroyed: false,
            rejection: '',
            // The message being answered, picked by the arrow of a bubble (chat-reply). The server keeps the
            // id in replyingToId and clears it after the send: then the strip goes away by itself.
            reply: null,
            get replying() {
                return this.reply !== null && Number(this.$wire.replyingToId) === this.reply.id
            },
            startReply(detail) {
                if (! detail || ! detail.id) return

                this.reply = { id: Number(detail.id), author: String(detail.author ?? ''), excerpt: String(detail.excerpt ?? '') }
                this.$wire.replyingToId = this.reply.id
                this.$nextTick(() => this.$root.querySelector('textarea')?.focus())
            },
            cancelReply() {
                this.reply = null
                this.$wire.replyingToId = null
            },
            // Esc belongs first to what is open above the field: the emoji panel, the quick messages, a modal,
            // the client profile panel. The history panel has no Esc of its own, so Esc still cancels the reply there.
            replyLayerOpen() {
                return this.quickOpen
                    || document.querySelector('.fi-modal-open') !== null
                    || Array.from(document.querySelectorAll('[data-emoji-panel], [data-merge-modal], [data-profile-panel]')).some((panel) => panel.getClientRects().length > 0)
            },
            get busy() {
                return this.uploading || this.sending || this.starting || this.quickLoading
            },
            get hasContent() {
                return this.items.length > 0 || String(this.$wire.body ?? '').trim() !== ''
            },
            get clock() {
                return Math.floor(this.seconds / 60) + ':' + String(this.seconds % 60).padStart(2, '0')
            },
            size(bytes) {
                return bytes < 1024 * 1024
                    ? Math.max(1, Math.round(bytes / 1024)) + ' KB'
                    : (bytes / (1024 * 1024)).toFixed(1).replace('.', ',') + ' MB'
            },
            details(item) {
                if (! item.pages) return this.size(item.size)

                return (item.pages === 1 ? '1 página' : item.pages + ' páginas') + ' · ' + this.size(item.size)
            },
            // The first page of a PDF in its square, when window.laraPdf can draw it; the upload never
            // waits for it. The item may have left the list in the meantime: then the picture goes too.
            thumbnail(key, file) {
                if (! window.laraPdf) return

                window.laraPdf.thumbnail(file, { width: 40 })
                    .then((thumb) => {
                        const item = this.items.find((other) => other.key === key)

                        if (! item || item.url) {
                            URL.revokeObjectURL(thumb.url)

                            return
                        }

                        item.url = thumb.url
                        item.pages = thumb.pages
                    })
                    .catch(() => {})
            },
            pick() {
                if (this.canAttach && ! this.busy) this.$refs.picker.click()
            },
            addFiles(list) {
                if (this.noteMode) {
                    this.notify('Envie ou remova os anexos antes de escrever uma nota.')

                    return
                }

                if (! this.canAttach || this.recording || this.sending) return

                const reasons = []

                for (const file of Array.from(list ?? [])) {
                    const name = file.name || 'imagem'

                    if (! this.types.includes(file.type)) {
                        reasons.push(name + ': envie foto JPG ou PNG, ou PDF.')
                    } else if (file.size > this.maxBytes) {
                        reasons.push(name + ' passa de 10 MB.')
                    } else if (this.items.length >= this.maxFiles) {
                        reasons.push('Envie no máximo 10 arquivos de cada vez.')
                        break
                    } else {
                        const pdf = file.type === 'application/pdf'

                        this.items.push({ key: ++this.sequence, file, name, size: file.size, pdf, pages: null, url: pdf ? null : URL.createObjectURL(file), progress: 0, uploaded: false })

                        if (pdf) this.thumbnail(this.sequence, file)
                    }
                }

                this.rejection = reasons.join(' ')
                this.uploadNext()
            },
            async uploadNext() {
                if (this.uploading || this.destroyed) return

                const index = this.items.findIndex((item) => ! item.uploaded)

                if (index === -1) return

                const item = this.items[index]
                this.uploading = true

                // A big photo goes up already reduced (longest side 2048px, JPEG); the rest as it is.
                if (! item.pdf && window.laraShrinkImage) {
                    const file = await window.laraShrinkImage(item.file).catch(() => item.file)

                    if (this.destroyed) return

                    item.file = file
                    item.size = file.size
                }

                this.$wire.upload(
                    'attachments.' + index,
                    item.file,
                    () => {
                        item.uploaded = true
                        this.uploading = false
                        this.uploadNext()
                    },
                    () => {
                        this.forget(item)
                        this.rejection = item.name + ' não foi carregado. Tente de novo.'
                        this.uploading = false
                        this.uploadNext()
                    },
                    (event) => (item.progress = event.detail.progress),
                )
            },
            forget(item) {
                if (item.url) URL.revokeObjectURL(item.url)
                this.items = this.items.filter((other) => other.key !== item.key)
            },
            remove(index) {
                if (this.uploading || this.sending) return

                const item = this.items[index]

                if (! item) return

                this.forget(item)
                this.rejection = ''

                if (item.uploaded) this.$wire.removeAttachment(index)
            },
            clear() {
                this.items.forEach((item) => item.url && URL.revokeObjectURL(item.url))
                this.items = []
            },
            onPaste(event) {
                const files = Array.from(event.clipboardData?.files ?? []).filter((file) => file.type.startsWith('image/'))

                if (files.length === 0) return

                event.preventDefault()
                this.addFiles(files)
            },
            toggleNote() {
                if (! this.noteMode && (this.items.length > 0 || this.recording || this.starting)) {
                    this.notify('Envie ou remova os anexos antes de escrever uma nota.')

                    return
                }

                this.noteMode = ! this.noteMode
                this.$nextTick(() => this.$root.querySelector('textarea')?.focus())
            },
            async submit() {
                if (this.busy || this.recording) return

                if (this.items.length === 0 || this.noteMode) {
                    this.sending = true

                    try {
                        await this.$wire.send()
                    } finally {
                        this.sending = false
                    }

                    return
                }

                this.sending = true

                try {
                    await this.$wire.sendAttachments()
                } finally {
                    this.sending = false
                }

                if ((this.$wire.attachments ?? []).length === 0) this.clear()
            },
            notify(title) {
                new FilamentNotification().title(title).danger().send()
            },
            recorderTimedOut(error) {
                return error?.name === 'TimeoutError'
            },
            async startRecording() {
                if (! this.canAttach || this.busy || this.recording || this.noteMode) return

                this.starting = true

                try {
                    await window.laraRecorder.start()
                } catch (error) {
                    this.starting = false
                    this.recording = false

                    if (this.recorderTimedOut(error)) {
                        this.notify('Não foi possível gravar o áudio. Tente de novo.')

                        return
                    }

                    const unavailable = ! window.laraRecorder || ['NotAllowedError', 'NotFoundError', 'SecurityError'].includes(error?.name)
                    this.notify(unavailable ? 'Libere o microfone nas configurações do navegador para gravar áudio' : 'Não foi possível começar a gravação. Tente de novo.')

                    return
                }

                this.starting = false

                if (this.destroyed) {
                    window.laraRecorder.cancel()

                    return
                }

                this.seconds = 0
                this.recording = true
                this.timer = setInterval(() => {
                    this.seconds++

                    if (this.seconds >= this.maxSeconds) this.finishRecording()
                }, 1000)
            },
            stopTimer() {
                clearInterval(this.timer)
                this.timer = null
            },
            cancelRecording() {
                this.stopTimer()
                this.recording = false
                window.laraRecorder?.cancel()
            },
            async finishRecording() {
                if (! this.recording) return

                this.stopTimer()
                this.recording = false
                this.sending = true

                try {
                    const file = await window.laraRecorder.stop()

                    await new Promise((resolve, reject) => this.$wire.upload('voice', file, resolve, reject))
                    this.$dispatch('chat-sending')
                    await this.$wire.sendVoice()
                } catch (error) {
                    this.notify(this.recorderTimedOut(error) ? 'Não foi possível gravar o áudio. Tente de novo.' : 'O áudio não foi enviado. Tente de novo.')
                } finally {
                    this.sending = false
                    this.starting = false
                    this.recording = false
                }
            },
            quickItems: [],
            quickLoaded: false,
            quickOpen: false,
            quickSearch: '',
            quickSending: false,
            // Raised while the images of Editar are downloaded: Enter would send the text alone.
            quickLoading: false,
            quickFold(text) {
                return String(text ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
            },
            get quickFiltered() {
                const term = this.quickFold(this.quickSearch).trim()

                if (term === '') return this.quickItems

                return this.quickItems.filter((item) => this.quickFold(item.title).includes(term) || this.quickFold(item.body).includes(term))
            },
            toggleQuick() {
                if (this.quickOpen) {
                    this.closeQuick()

                    return
                }

                if (this.busy || this.recording || this.noteMode) return

                this.quickOpen = true
                this.$dispatch('chat-panel-opened', 'quick')
                this.$nextTick(() => {
                    if (window.matchMedia('(min-width: 1024px)').matches) this.$refs.quickSearch?.focus()
                })
                this.loadQuick()
            },
            async loadQuick() {
                // Asked again on every opening: what is read here is what the send button sends.
                try {
                    const items = await this.$wire.loadQuickMessages()

                    if (Array.isArray(items)) this.quickItems = items
                } catch (error) {
                    // The list already on screen stays.
                } finally {
                    this.quickLoaded = true
                }
            },
            closeQuick() {
                this.quickOpen = false
                this.quickSearch = ''
            },
            insertQuick(item) {
                const current = String(this.$wire.body ?? '')

                if (item.body !== '') {
                    this.$wire.body = current.trim() === '' ? item.body : current.replace(/\s+$/, '') + '\n' + item.body
                }

                this.closeQuick()
                this.attachQuickImages(item)
                this.$nextTick(() => {
                    const field = this.$root.querySelector('textarea')

                    if (! field) return

                    field.focus()
                    field.setSelectionRange(field.value.length, field.value.length)
                    field.scrollTop = field.scrollHeight
                })
            },
            // The images of a quick message go to the files waiting, as the clip would: downloaded from
            // the app (same origin), then the same rules, reduction and upload of addFiles.
            async attachQuickImages(item) {
                const urls = Array.isArray(item.images) ? item.images : []

                if (urls.length === 0) return

                // The same conditions that make addFiles drop the files: said here, not dropped in silence.
                if (! this.canAttach || this.recording || this.sending) {
                    this.rejection = item.title + ': as imagens não foram colocadas no campo agora. Tente de novo.'

                    return
                }

                let results = []
                this.quickLoading = true

                try {
                    results = await Promise.all(urls.map(async (url, i) => {
                        try {
                            const response = await fetch(url, { credentials: 'same-origin' })

                            if (! response.ok) return null

                            const blob = await response.blob()

                            return new File([blob], 'imagem-' + (i + 1) + '.jpg', { type: 'image/jpeg' })
                        } catch (error) {
                            return null
                        }
                    }))
                } finally {
                    this.quickLoading = false
                }

                if (this.destroyed) return

                const files = results.filter((file) => file !== null)
                const failed = results.length - files.length

                if (files.length > 0) this.addFiles(files)

                if (failed > 0) {
                    const notice = item.title + ': uma imagem não foi carregada.'

                    this.rejection = this.rejection === '' ? notice : this.rejection + ' ' + notice
                }
            },
            async sendQuick(item) {
                if (this.busy || this.quickSending || this.recording || this.noteMode) return

                this.quickSending = true
                this.$dispatch('chat-sending')

                try {
                    await this.$wire.sendQuickMessage(item.id)
                } finally {
                    this.quickSending = false
                    this.closeQuick()
                }
            },
            destroy() {
                this.destroyed = true
                this.cancelRecording()
                this.clear()
            },
        }"
        x-on:submit.prevent="submit()"
        x-on:chat-add-files.window="addFiles($event.detail.files)"
        x-on:chat-reply.window="startReply($event.detail)"
        {{-- Captured on the window, before the emoji panel and the quick messages close on the same key. --}}
        x-on:keydown.escape.window.capture="replying && ! replyLayerOpen() && cancelReply()"
        x-on:pagehide.window="cancelRecording()"
    @elseif ($notesOnly)
        x-data="{ noteMode: true }"
        wire:submit="sendNote"
    @elseif ($notes)
        x-data="{
            noteMode: $wire.entangle('noteMode'),
            toggleNote() {
                this.noteMode = ! this.noteMode
                this.$nextTick(() => this.$root.querySelector('textarea')?.focus())
            },
        }"
        wire:submit="send"
    @else
        wire:submit="send"
    @endif
    {{ $attributes->class(['border-t border-gray-200 px-3 pt-2 pb-[max(0.75rem,env(safe-area-inset-bottom))] lg:px-4 dark:border-white/10', 'relative' => $quick || $emoji]) }}
>
    @if ($quick)
        {{-- The list of quick messages, above the field. Items and empty states are all drawn by Alpine
             from the list the server answers when the panel opens; Enter in the search never submits. --}}
        <div
            data-quick-panel
            x-show="quickOpen"
            x-cloak
            x-on:click.outside="closeQuick()"
            x-on:keydown.escape.window="closeQuick()"
            x-on:chat-panel-opened.window="if ($event.detail !== 'quick') closeQuick()"
            role="dialog"
            aria-label="Mensagens rápidas"
            class="absolute inset-x-3 bottom-full z-20 mb-1 flex max-h-[60vh] flex-col overflow-hidden rounded-xl bg-white shadow-lg ring-1 ring-gray-950/10 lg:left-auto lg:max-h-96 lg:w-96 dark:bg-gray-900 dark:ring-white/20"
        >
            <div class="border-b border-gray-200 p-3 dark:border-white/10">
                <p class="mb-2 flex items-center gap-1.5 text-sm font-semibold text-gray-950 dark:text-white">
                    <x-filament::icon icon="heroicon-m-bolt" class="size-4 shrink-0 text-primary-600" />
                    Mensagens rápidas
                </p>
                <input
                    type="search"
                    x-ref="quickSearch"
                    x-model="quickSearch"
                    x-on:keydown.enter.prevent
                    placeholder="Buscar por título ou texto"
                    aria-label="Buscar por título ou texto"
                    autocomplete="off"
                    class="block min-h-11 w-full rounded-lg border-0 bg-white px-3 py-2 text-base text-gray-950 shadow-sm ring-1 ring-gray-950/10 placeholder:text-gray-400 focus:ring-2 focus:ring-primary-600 lg:min-h-0 lg:py-1.5 lg:text-sm dark:bg-white/5 dark:text-white dark:ring-white/20"
                />
            </div>
            <div class="min-h-0 flex-1 divide-y divide-gray-100 overflow-y-auto dark:divide-white/10">
                <template x-for="item in quickFiltered" x-bind:key="item.id">
                    <div data-quick-item class="px-3 py-2">
                        <p class="truncate text-sm font-semibold text-gray-950 dark:text-white" x-text="item.title"></p>
                        <div data-quick-thumbs x-show="item.images.length > 0" class="mt-1 flex flex-wrap gap-1.5">
                            <template x-for="(src, index) in item.images" x-bind:key="index">
                                <img x-bind:src="src" alt="" loading="lazy" class="size-10 rounded-md object-cover ring-1 ring-gray-950/10 dark:ring-white/20" />
                            </template>
                        </div>
                        <p x-show="item.body !== ''" class="line-clamp-2 whitespace-pre-line break-words text-sm text-gray-600 dark:text-gray-400" x-text="item.body" x-bind:title="item.body"></p>
                        <div class="mt-1.5 flex justify-end gap-2">
                            <button
                                type="button"
                                data-quick-insert
                                title="Colocar no campo para editar antes de enviar"
                                x-on:click="insertQuick(item)"
                                x-bind:disabled="busy || quickSending"
                                class="inline-flex min-h-11 items-center gap-1 rounded-lg px-3 text-sm font-semibold text-gray-700 ring-1 ring-gray-950/10 transition hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-primary-600 disabled:opacity-60 lg:min-h-8 dark:text-gray-200 dark:ring-white/20 dark:hover:bg-white/5"
                            >
                                <x-filament::icon icon="heroicon-m-pencil" class="size-4" />
                                Editar
                            </button>
                            <button
                                type="button"
                                data-quick-send
                                title="Enviar agora"
                                x-on:click="sendQuick(item)"
                                x-bind:disabled="busy || quickSending"
                                class="inline-flex min-h-11 items-center gap-1 rounded-lg bg-primary-600 px-3 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-500 focus-visible:ring-2 focus-visible:ring-primary-600 focus-visible:ring-offset-2 disabled:opacity-60 lg:min-h-8"
                            >
                                <x-filament::icon icon="heroicon-m-paper-airplane" class="size-4" />
                                Enviar
                            </button>
                        </div>
                    </div>
                </template>
                <p x-show="quickItems.length > 0 && quickFiltered.length === 0" x-cloak class="px-3 py-6 text-center text-sm text-gray-500">
                    Nenhuma mensagem encontrada
                </p>
                <p x-show="! quickLoaded && quickItems.length === 0" class="px-3 py-6 text-center text-sm text-gray-500">
                    Carregando…
                </p>
                <p data-quick-empty x-show="quickLoaded && quickItems.length === 0" x-cloak class="px-3 py-6 text-center text-sm text-gray-500">
                    Nenhuma mensagem rápida cadastrada.
                    <a href="{{ $quickMessagesUrl }}" class="font-semibold text-primary-600 hover:underline dark:text-primary-400">Cadastrar</a>
                </p>
            </div>
        </div>
    @endif
    @if ($attachments)
        {{-- The message being answered, above the files waiting; the note tab hides it without dropping it. --}}
        <div
            data-reply-preview
            x-show="replying && ! noteMode"
            x-cloak
            class="mb-2 flex items-start gap-2 rounded-lg border-l-4 border-primary-500 bg-gray-50 py-1 pl-3 pr-1 dark:bg-white/5"
        >
            <div class="min-w-0 flex-1 py-0.5">
                <p class="truncate text-xs font-semibold text-primary-700 dark:text-primary-300">Respondendo a <span x-text="reply?.author"></span></p>
                <p class="truncate text-xs text-gray-600 dark:text-gray-300" x-text="reply?.excerpt"></p>
            </div>
            <button
                type="button"
                aria-label="Cancelar resposta"
                title="Cancelar resposta"
                x-on:click="cancelReply()"
                class="flex size-11 shrink-0 items-center justify-center rounded-full text-gray-500 hover:bg-gray-200 hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-primary-600 lg:size-7 dark:hover:bg-white/10 dark:hover:text-gray-200"
            >
                <x-filament::icon icon="heroicon-m-x-mark" class="size-5 lg:size-4" />
            </button>
        </div>
        {{-- The files waiting to go: thumbnail or PDF icon, name and size, and an X to drop each one. --}}
        <div x-show="items.length > 0" x-cloak data-attachments-preview class="mb-2 flex gap-2 overflow-x-auto pb-1">
            <template x-for="(item, index) in items" x-bind:key="item.key">
                <div class="relative flex w-52 shrink-0 items-center gap-2 overflow-hidden rounded-lg bg-white p-1.5 shadow-sm ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/20">
                    {{-- A background, not an <img>: the thread's message images stay the only images there. --}}
                    <template x-if="item.url">
                        <div x-bind:style="'background-image: url(' + item.url + ')'" x-bind:class="item.pdf ? 'bg-top' : 'bg-center'" class="size-10 shrink-0 rounded-md bg-gray-100 bg-cover dark:bg-white/10" aria-hidden="true"></div>
                    </template>
                    <template x-if="item.pdf && ! item.url">
                        <div class="flex size-10 shrink-0 items-center justify-center rounded-md bg-danger-50 text-danger-600 dark:bg-danger-500/10 dark:text-danger-400">
                            <x-filament::icon icon="heroicon-o-document-text" class="size-6" />
                        </div>
                    </template>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-xs font-medium text-gray-950 dark:text-white" x-text="item.name"></p>
                        <p class="text-xs text-gray-500" x-text="item.uploaded ? details(item) : 'Carregando… ' + item.progress + '%'"></p>
                    </div>
                    <button
                        type="button"
                        x-on:click="remove(index)"
                        x-bind:disabled="uploading || sending"
                        x-bind:aria-label="'Remover ' + item.name"
                        class="flex size-11 shrink-0 items-center justify-center rounded-full text-gray-500 hover:bg-gray-100 hover:text-gray-700 disabled:opacity-40 lg:size-8 dark:hover:bg-white/10 dark:hover:text-gray-200"
                    >
                        <x-filament::icon icon="heroicon-m-x-mark" class="size-5" />
                    </button>
                    <div x-show="! item.uploaded" class="absolute inset-x-0 bottom-0 h-0.5 bg-gray-100 dark:bg-white/10">
                        <div class="h-full bg-primary-600 transition-all" x-bind:style="'width: ' + item.progress + '%'"></div>
                    </div>
                </div>
            </template>
        </div>
        <p x-show="rejection !== ''" x-cloak x-text="rejection" class="mb-1 text-xs text-danger-600 dark:text-danger-400"></p>
    @endif

    {{-- Tabs on the left (reply / note), the conversation's notices on the right (`context` slot), one line. --}}
    @if ($notes || $notesOnly || isset($context))
        <div data-composer-context class="mb-2 flex min-h-7 flex-wrap items-center justify-between gap-x-3 gap-y-1">
            @if ($notes || $notesOnly)
                <div role="tablist" aria-label="Tipo de mensagem" class="flex shrink-0 items-center gap-1">
                    @if ($notes)
                        <button
                            type="button"
                            role="tab"
                            data-note-tab="reply"
                            aria-selected="{{ $noteOn ? 'false' : 'true' }}"
                            x-bind:aria-selected="noteMode ? 'false' : 'true'"
                            x-on:click="if (noteMode) toggleNote()"
                            @class([$tabBase, $tabReplyOn => ! $noteOn, $tabOff => $noteOn])
                            x-bind:class="{ '{{ $tabReplyOn }}': ! noteMode, '{{ $tabOff }}': noteMode }"
                        >
                            {{ $replyLabel }}
                        </button>
                    @elseif (filled($replyLocked))
                        {{-- Shown disabled, not hidden: the lock and its reason say why there is no reply here. --}}
                        <button
                            type="button"
                            role="tab"
                            data-note-tab="reply"
                            aria-selected="false"
                            aria-disabled="true"
                            disabled
                            title="{{ $replyLocked }}"
                            class="{{ $tabBase }} cursor-not-allowed text-gray-400 dark:text-gray-500"
                        >
                            <x-filament::icon icon="heroicon-m-lock-closed" class="size-4" />
                            {{ $replyLabel }}
                            <span class="sr-only">({{ $replyLocked }})</span>
                        </button>
                    @endif
                    <button
                        type="button"
                        role="tab"
                        data-note-tab="note"
                        aria-selected="{{ $noteOn ? 'true' : 'false' }}"
                        @if ($notes)
                            x-bind:aria-selected="noteMode ? 'true' : 'false'"
                            x-on:click="if (! noteMode) toggleNote()"
                            x-bind:class="{ '{{ $tabNoteOn }}': noteMode, '{{ $tabOff }}': ! noteMode }"
                        @endif
                        @class([$tabBase, $tabNoteOn => $noteOn, $tabOff => ! $noteOn])
                    >
                        <x-filament::icon icon="heroicon-m-pencil-square" class="size-4" />
                        {{ $noteHint }}
                    </button>
                </div>
            @endif
            @isset($context)
                <div class="lara-touch-actions flex min-w-0 flex-1 flex-wrap items-center justify-end gap-x-3 gap-y-1 text-xs text-gray-600 dark:text-gray-300">
                    {{ $context }}
                </div>
            @endisset
        </div>
    @endif

    {{-- One box: emoji and clip on the left, the text, then bolt and microphone or send on the right. --}}
    <div
        data-composer-box
        @class(['flex items-end gap-0.5 rounded-xl p-1 ring-1 transition', $boxOn => $noteOn, $boxOff => ! $noteOn])
        @if ($notes) x-bind:class="{ '{{ $boxOn }}': noteMode, '{{ $boxOff }}': ! noteMode }" @endif
        x-data="{
            resize() {
                const field = this.$refs.field

                field.style.height = 'auto'
                field.style.height = field.scrollHeight + 'px'
            },
            onEnter(event) {
                if (event.shiftKey || event.isComposing || window.matchMedia('(pointer: coarse)').matches) return

                event.preventDefault()
                this.$refs.field.form.requestSubmit()
            },
        }"
        x-effect="$wire.body; $nextTick(() => resize())"
    >
        @if ($emoji)
            <x-chat.emoji-picker :recordable="$attachments" button-class="lg:size-9" />
        @endif
        @if ($attachments)
            <input
                type="file"
                x-ref="picker"
                multiple
                accept="image/jpeg,image/png,application/pdf"
                class="hidden"
                tabindex="-1"
                x-on:change="addFiles($event.target.files); $event.target.value = ''"
            />
            <button
                type="button"
                aria-label="Anexar arquivo"
                title="Anexar arquivo"
                x-show="! recording && ! noteMode"
                @style(['display: none' => $noteOn])
                x-on:click="pick()"
                x-bind:disabled="! canAttach || busy"
                @disabled(! $canAttach)
                class="{{ $tool }}"
            >
                <x-filament::icon icon="heroicon-m-paper-clip" class="size-5" />
            </button>
        @endif
        <textarea
            x-ref="field"
            wire:model="body"
            rows="1"
            placeholder="{{ $noteOn ? $notePlaceholder : $placeholder }}"
            aria-label="{{ $noteOn ? $notePlaceholder : $placeholder }}"
            x-on:input="resize()"
            x-on:keydown.enter="onEnter($event)"
            @if ($attachments)
                x-show="! recording"
                x-on:paste="onPaste($event)"
            @endif
            @if ($notes)
                x-bind:placeholder="noteMode ? @js($notePlaceholder) : @js($placeholder)"
                x-bind:aria-label="noteMode ? @js($notePlaceholder) : @js($placeholder)"
                x-bind:class="{ '{{ $fieldOn }}': noteMode, '{{ $fieldOff }}': ! noteMode }"
            @endif
            @class([
                'block max-h-36 min-h-11 w-full min-w-0 flex-1 resize-none overflow-y-auto border-0 bg-transparent px-2 py-2.5 text-base shadow-none ring-0 outline-none focus:outline-none focus:ring-0 lg:min-h-9 lg:py-2 lg:text-sm',
                $fieldOn => $noteOn,
                $fieldOff => ! $noteOn,
            ])
        ></textarea>
        @if ($attachments)
            {{-- While recording the field gives way to the recording band: red dot, timer, discard. --}}
            <div
                x-show="recording"
                x-cloak
                data-recording-band
                class="flex min-h-11 min-w-0 flex-1 items-center gap-3 px-2 lg:min-h-9"
            >
                <span class="size-2.5 shrink-0 animate-pulse rounded-full bg-danger-600" aria-hidden="true"></span>
                <span class="text-base tabular-nums text-gray-950 lg:text-sm dark:text-white" x-text="clock">0:00</span>
                <span class="flex-1 truncate text-sm text-gray-500">Gravando áudio</span>
                <button
                    type="button"
                    aria-label="Descartar áudio"
                    title="Descartar áudio"
                    x-on:click="cancelRecording()"
                    class="{{ $tool }} hover:text-danger-600"
                >
                    <x-filament::icon icon="heroicon-m-trash" class="size-5" />
                </button>
            </div>
        @endif
        @if ($quick)
            <button
                type="button"
                data-quick-toggle
                aria-label="Mensagens rápidas"
                title="Mensagens rápidas"
                aria-haspopup="dialog"
                x-bind:aria-expanded="quickOpen ? 'true' : 'false'"
                x-show="! recording && ! noteMode"
                @style(['display: none' => $noteOn])
                x-on:click.stop="toggleQuick()"
                x-bind:disabled="busy"
                x-bind:class="quickOpen ? 'bg-primary-50 text-primary-600 dark:bg-primary-500/10 dark:text-primary-400' : ''"
                class="{{ $tool }}"
            >
                <x-filament::icon icon="heroicon-m-bolt" class="size-5" />
            </button>
        @endif
        {{-- Phones: a round, thumb-sized icon. Desktop: a labelled button. --}}
        <div class="contents" @if ($attachments) x-show="(hasContent || noteMode) && ! recording" @endif>
            <button
                type="submit"
                aria-label="{{ $noteOn ? 'Enviar nota' : 'Enviar' }}"
                wire:loading.attr="disabled"
                wire:target="{{ $notesOnly ? 'sendNote' : ($attachments ? 'send,sendAttachments' : 'send') }}"
                @if ($attachments) x-bind:disabled="busy" @endif
                @if ($notes)
                    x-bind:aria-label="noteMode ? 'Enviar nota' : 'Enviar'"
                    x-bind:class="{ '{{ $sendOn }}': noteMode, '{{ $sendOff }}': ! noteMode }"
                @endif
                @class([
                    'flex size-11 shrink-0 items-center justify-center rounded-lg shadow-sm transition focus-visible:ring-2 focus-visible:ring-offset-2 disabled:opacity-60 lg:hidden',
                    $sendOn => $noteOn,
                    $sendOff => ! $noteOn,
                ])
            >
                <x-filament::icon icon="heroicon-m-paper-airplane" class="size-5" />
            </button>
            @unless ($notesOnly)
                <div class="hidden lg:block" @if ($notes) x-show="! noteMode" @style(['display: none' => $noteOn]) @endif>
                    <x-filament::button type="submit" size="sm" icon="heroicon-m-paper-airplane">Enviar</x-filament::button>
                </div>
            @endunless
            @if ($notes || $notesOnly)
                {{-- Desktop: the yellow button of the note, so the field and the button say the same thing. --}}
                <div class="hidden lg:block" @if ($notes) x-show="noteMode" @style(['display: none' => ! $noteOn]) @endif>
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        wire:target="{{ $notesOnly ? 'sendNote' : 'send' }}"
                        @if ($attachments) x-bind:disabled="busy" @endif
                        class="inline-flex items-center gap-1.5 rounded-lg bg-yellow-400 px-3 py-1.5 text-sm font-semibold text-yellow-950 shadow-sm transition hover:bg-yellow-300 focus-visible:ring-2 focus-visible:ring-yellow-600 disabled:opacity-60"
                    >
                        <x-filament::icon icon="heroicon-m-paper-airplane" class="size-4" />
                        Enviar nota
                    </button>
                </div>
            @endif
        </div>
        @if ($attachments)
            <button
                type="button"
                aria-label="Gravar áudio"
                title="Gravar áudio"
                x-show="! hasContent && ! recording && ! noteMode"
                @style(['display: none' => $noteOn])
                x-on:click="startRecording()"
                x-bind:disabled="! canAttach || busy"
                @disabled(! $canAttach)
                class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-primary-600 text-white shadow-sm transition hover:bg-primary-500 focus-visible:ring-2 focus-visible:ring-primary-600 focus-visible:ring-offset-2 disabled:opacity-60 disabled:hover:bg-primary-600 lg:size-9"
            >
                <x-filament::icon icon="heroicon-m-microphone" class="size-5" x-show="! starting && ! sending" />
                <x-filament::loading-indicator class="size-5" x-show="starting || sending" x-cloak />
            </button>
            <button
                type="button"
                aria-label="Enviar áudio"
                title="Enviar áudio"
                x-show="recording"
                x-cloak
                x-on:click="finishRecording()"
                class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-primary-600 text-white shadow-sm transition hover:bg-primary-500 focus-visible:ring-2 focus-visible:ring-primary-600 focus-visible:ring-offset-2 lg:size-9"
            >
                <x-filament::icon icon="heroicon-m-paper-airplane" class="size-5" />
            </button>
        @endif
    </div>
    @error('body')
        <p class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
    @enderror
    @if ($attachments)
        @foreach (['attachments', 'attachments.*', 'voice'] as $field)
            @error($field)
                <p class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
            @enderror
        @endforeach
    @endif
</form>
