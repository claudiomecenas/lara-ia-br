<div
    x-data="laraRealtimeAlerts({
        userId: @js($userId),
        scope: @js($scope),
        stageIds: @js($stageIds),
        sound: @js($sound),
        browserNotifications: @js($browserNotifications),
        chatUrl: @js($chatUrl),
    })"
    x-effect="setTitle($wire.count)"
>
    <div
        x-cloak
        x-show="soundLocked"
        class="fixed bottom-[calc(var(--lara-nav-h,0px)+5rem)] left-1/2 z-50 w-max max-w-[calc(100vw-2rem)] -translate-x-1/2 rounded-lg lg:bottom-4 bg-gray-900 px-4 py-2 text-sm text-white shadow-lg dark:bg-white dark:text-gray-900"
    >
        Clique em qualquer lugar para ativar o som dos avisos
    </div>

<script>
    window.laraRealtime ??= { connected: false }

    document.addEventListener('alpine:init', () => Alpine.data('laraRealtimeAlerts', (settings) => ({
        soundLocked: false,
        audio: null,

        init() {
            if (settings.sound) {
                this.prepareAudio()
            }

            const start = () => this.listen()
            window.Echo ? start() : window.addEventListener('EchoLoaded', start, { once: true })
        },

        listen() {
            const channel = window.Echo.private(@js(\App\Support\TenantChannel::name()))

            channel.listen('.message.received', (event) => {
                if (! this.concernsMe(event)) return
                this.play('message')
                this.notify(event.contact_name, event.preview, event.conversation_id)
            })

            channel.listen('.conversation.handed-off', (event) => {
                if (! this.concernsMe({ ...event, pending: true, assigned_user_id: null })) return
                this.play('handoff')
                this.notify(event.contact_name, `Transferida pela IA para ${event.stage_name}`, event.conversation_id)
            })

            this.trackConnection()
        },

        concernsMe(event) {
            if (settings.scope === 'all' || event.assigned_user_id === settings.userId) return true
            if (event.pending !== true) return false

            const stageIds = this.$wire.stageIds ?? settings.stageIds

            return stageIds.length === 0
                || event.stage_has_people === false
                || stageIds.includes(event.stage_id)
        },

        trackConnection() {
            const connection = window.Echo.connector?.pusher?.connection
            if (! connection) return

            let wasConnected = connection.state === 'connected'
            window.laraRealtime.connected = wasConnected

            connection.bind('state_change', ({ current }) => {
                const connected = current === 'connected'
                window.laraRealtime.connected = connected

                if (connected && wasConnected === false) {
                    Livewire.dispatch('lara-realtime-reconnected')
                }

                if (connected) wasConnected = true
                if (! connected && wasConnected) wasConnected = false
            })
        },

        prepareAudio() {
            const AudioContext = window.AudioContext || window.webkitAudioContext
            if (! AudioContext) return

            this.audio = new AudioContext()

            // Re-armed until the browser lets audio run; it can suspend again later (sleep, mobile interruptions).
            const unlock = () => this.audio.resume().then(() => {
                if (this.audio.state !== 'running') return
                this.soundLocked = false
                document.removeEventListener('pointerdown', unlock)
                document.removeEventListener('keydown', unlock)
            }).catch(() => {})
            const arm = () => {
                this.soundLocked = this.audio.state !== 'running'
                if (! this.soundLocked) return
                document.addEventListener('pointerdown', unlock)
                document.addEventListener('keydown', unlock)
            }
            this.audio.onstatechange = arm
            arm()
        },

        play(kind) {
            if (! settings.sound || ! this.audio || this.audio.state !== 'running') return

            const notes = kind === 'handoff'
                ? [[660, 0, 0.22], [990, 0.26, 0.32]]
                : [[880, 0, 0.14]]

            const now = this.audio.currentTime

            for (const [frequency, offset, length] of notes) {
                const oscillator = this.audio.createOscillator()
                const gain = this.audio.createGain()
                oscillator.type = 'sine'
                oscillator.frequency.value = frequency
                gain.gain.setValueAtTime(0.0001, now + offset)
                gain.gain.exponentialRampToValueAtTime(0.25, now + offset + 0.02)
                gain.gain.exponentialRampToValueAtTime(0.0001, now + offset + length)
                oscillator.connect(gain).connect(this.audio.destination)
                oscillator.start(now + offset)
                oscillator.stop(now + offset + length + 0.02)
            }
        },

        notify(title, body, conversationId) {
            if (! settings.browserNotifications || ! ('Notification' in window)) return
            if (Notification.permission !== 'granted' || ! document.hidden) return

            const notification = new Notification(title, { body, tag: `conversa-${conversationId}` })

            notification.onclick = () => {
                window.focus()
                window.location.href = `${settings.chatUrl}?conversa=${conversationId}`
                notification.close()
            }
        },

        setTitle(count) {
            const base = document.title.replace(/^\(\d+\)\s/, '')
            document.title = count > 0 ? `(${count}) ${base}` : base
        },
    })))
</script>
</div>
