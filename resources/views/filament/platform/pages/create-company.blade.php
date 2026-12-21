<x-filament-panels::page>
    @if ($delivery !== null)
        {{-- Only in the answer of the creation. The form steps aside so that nothing here replaces this by accident. --}}
        <div
            class="lara-touch-actions flex scroll-mt-20 flex-col gap-6"
            x-data
            x-init="$el.scrollIntoView({ block: 'start' })"
            wire:key="delivery"
            data-delivery
        >
            <x-filament::callout
                color="warning"
                icon="heroicon-o-exclamation-triangle"
                heading="Copie agora: a senha e o segredo não voltam a aparecer"
                description="A senha e o segredo da API não serão mostrados de novo. Guarde os dois antes de sair desta página."
                role="status"
            />

            <x-filament::section heading="Empresa criada" icon="heroicon-o-check-circle" icon-color="success">
                <div class="grid gap-4 lg:grid-cols-2">
                    @foreach ($delivery as $label => $value)
                        <div x-data="{ copied: false, timer: null }">
                            <label for="delivery-{{ $loop->index }}" class="text-sm font-medium text-gray-950 dark:text-white">{{ $label }}</label>

                            <div class="mt-2 flex items-center gap-2">
                                <x-filament::input.wrapper class="min-w-0 flex-1">
                                    <x-filament::input
                                        type="text"
                                        :id="'delivery-'.$loop->index"
                                        :value="$value"
                                        x-ref="value"
                                        autocomplete="off"
                                        class="min-h-11 lg:min-h-0"
                                        readonly
                                        data-delivery-value
                                    />
                                </x-filament::input.wrapper>

                                {{-- In the browser only. Without the clipboard the value is left selected, to copy by hand. --}}
                                <button
                                    type="button"
                                    aria-label="Copiar: {{ $label }}"
                                    x-on:click="
                                        $refs.value.select()
                                        if (navigator.clipboard) {
                                            navigator.clipboard.writeText($refs.value.value).then(() => {
                                                copied = true
                                                clearTimeout(timer)
                                                timer = setTimeout(() => copied = false, 1500)
                                            }).catch(() => {})
                                        }
                                    "
                                    class="inline-flex min-h-11 min-w-20 shrink-0 items-center justify-center rounded-lg px-3 text-sm font-medium text-gray-700 ring-1 ring-gray-950/10 hover:bg-gray-50 lg:min-h-9 dark:text-gray-200 dark:ring-white/20 dark:hover:bg-white/5"
                                    data-delivery-copy
                                >
                                    <span x-show="! copied">Copiar</span>
                                    <span x-show="copied" x-cloak role="status">Copiado</span>
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>

            <div>
                <x-filament::button tag="a" :href="$exitUrl" color="gray">Ir para a lista de empresas</x-filament::button>
            </div>
        </div>
    @else
        @if ($failure !== null)
            <div
                class="scroll-mt-20"
                x-data
                x-init="$el.scrollIntoView({ block: 'start' })"
                wire:key="failure"
                role="alert"
                data-creation-failure
            >
                <x-filament::callout
                    color="danger"
                    icon="heroicon-o-x-circle"
                    heading="A empresa não foi criada"
                    :description="'A criação falhou no passo “'.$failure['step'].'”. Estado final: '.$failure['state'].'. O motivo técnico está no log da aplicação. '.$startOver"
                />
            </div>
        @endif

        <form wire:submit="create" wire:key="form" class="lara-touch-actions flex flex-col gap-6">
            {{ $this->form }}

            <div>
                <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="create" data-create-company>
                    <span wire:loading.remove wire:target="create">Criar empresa</span>
                    <span wire:loading wire:target="create">Criando a empresa…</span>
                </x-filament::button>
            </div>
        </form>
    @endif
</x-filament-panels::page>
