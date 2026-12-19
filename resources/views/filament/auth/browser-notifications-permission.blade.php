<div
    x-data="{
        state: ('Notification' in window) ? Notification.permission : 'unsupported',
        async ask() {
            if (! ('Notification' in window)) return
            this.state = await Notification.requestPermission()
        },
    }"
    class="flex flex-wrap items-center gap-3 text-sm"
>
    <x-filament::button type="button" size="sm" color="gray" x-on:click="ask()" x-show="state === 'default'">
        Permitir notificações do navegador
    </x-filament::button>
    <span x-show="state === 'granted'" class="text-success-600 dark:text-success-400">Notificações do navegador permitidas.</span>
    <span x-show="state === 'denied'" class="text-danger-600 dark:text-danger-400">Notificações bloqueadas no navegador. Libere nas configurações do site.</span>
    <span x-show="state === 'default'" class="text-gray-500">Ainda não pedidas.</span>
    <span x-show="state === 'unsupported'" class="text-gray-500">Este navegador não mostra notificações.</span>
</div>
