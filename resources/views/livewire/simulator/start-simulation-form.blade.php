<div class="mx-auto w-full max-w-xl rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
    <h2 class="text-base font-semibold text-gray-950 dark:text-white">Nova simulação</h2>
    <p class="mt-1 text-sm text-gray-500">
        Converse com a Bela como se fosse um lead. Nada vai para o WhatsApp e a equipe não é avisada.
    </p>

    @unless ($configured)
        <div class="mt-4 rounded-lg border border-warning-200 bg-warning-50 px-3 py-2 text-sm text-warning-800 dark:border-warning-900 dark:bg-warning-950/40 dark:text-warning-300">
            Configure N8N_SIMULATION_WEBHOOK_URL para usar o simulador
        </div>
    @endunless

    <form wire:submit="start" class="mt-4 space-y-4">
        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
            <input type="checkbox" wire:model.live="isClient" class="rounded text-primary-600" />
            Simular um cliente ou contato que já existe (sem marcar, a Bela atende um lead novo)
        </label>

        @if ($isClient)
            <div
                class="space-y-3"
                x-data="{
                    query: '',
                    options: {},
                    chosen: null,
                    async find() {
                        this.options = this.query.trim().length < 2 ? {} : await $wire.search(this.query)
                    },
                    choose(phone, label) {
                        this.chosen = label
                        this.options = {}
                        $wire.set('phone', phone, false)
                        $wire.set('manualPhone', null, false)
                    },
                }"
            >
                <div class="relative">
                    <label class="text-sm font-medium text-gray-950 dark:text-white" for="simulator-search">Buscar pelo nome</label>
                    <input
                        id="simulator-search"
                        type="search"
                        x-model="query"
                        x-on:input.debounce.400ms="find()"
                        placeholder="Digite pelo menos 2 letras"
                        autocomplete="off"
                        class="mt-1 block w-full rounded-lg border-0 bg-white px-3 py-2 text-sm text-gray-950 shadow-sm ring-1 ring-gray-950/10 focus:ring-2 focus:ring-primary-600 dark:bg-white/5 dark:text-white dark:ring-white/20"
                    />
                    <ul
                        x-show="Object.keys(options).length > 0"
                        x-cloak
                        class="absolute z-10 mt-1 max-h-64 w-full overflow-y-auto rounded-lg bg-white py-1 text-sm shadow-lg ring-1 ring-gray-950/10 dark:bg-gray-800 dark:ring-white/10"
                    >
                        <template x-for="[phone, label] in Object.entries(options)" :key="phone">
                            <li>
                                <button
                                    type="button"
                                    x-on:click="choose(phone, label)"
                                    x-text="label"
                                    class="block w-full px-3 py-2 text-left text-gray-950 hover:bg-gray-50 dark:text-white dark:hover:bg-white/5"
                                ></button>
                            </li>
                        </template>
                    </ul>
                    <p x-show="chosen" x-cloak class="mt-2 text-sm text-gray-700 dark:text-gray-300">
                        Escolhido: <span class="font-medium" x-text="chosen"></span>
                    </p>
                </div>

                @if ($lookupUnavailable)
                    <p class="text-xs text-warning-700 dark:text-warning-400">O LaraTransfer não respondeu; só os contatos do Lara Atende aparecem</p>
                @endif

                @error('phone')
                    <p class="text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                @enderror

                <div>
                    <label class="text-sm font-medium text-gray-950 dark:text-white" for="simulator-phone">Ou digite o telefone</label>
                    <input
                        id="simulator-phone"
                        type="tel"
                        wire:model="manualPhone"
                        x-on:input="chosen = null; $wire.set('phone', null, false)"
                        placeholder="11 99999-0000"
                        class="mt-1 block w-full rounded-lg border-0 bg-white px-3 py-2 text-sm text-gray-950 shadow-sm ring-1 ring-gray-950/10 focus:ring-2 focus:ring-primary-600 dark:bg-white/5 dark:text-white dark:ring-white/20"
                    />
                    @error('manualPhone')
                        <p class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        @endif

        <x-filament::button type="submit" icon="heroicon-m-play" :disabled="! $configured">
            Começar simulação
        </x-filament::button>
    </form>
</div>
