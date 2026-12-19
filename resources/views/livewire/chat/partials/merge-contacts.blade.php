{{-- The merge window of the client panel, one for the three ways in (email alert, phone alert, "Unir com outro
     contato"). The choice step searches or lists the owners of an email; the confirm step shows both contacts.
     Full screen on phones, a centered dialog from lg. Esc closes it before the panel (the panel skips Esc while
     [data-merge-modal] is on screen). From lg it lives in the panel's stacking context (z-20), under the top
     bar: the top padding keeps the dialog clear of it. No double quote inside x-data. --}}
@php
    $sides = $mergeChoosing ? [] : $this->mergeSides();
    $mergeHasClient = collect($sides)->contains('client', true);
    $radio = 'flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-950 has-[:checked]:border-primary-500 has-[:checked]:bg-primary-50 lg:min-h-0 dark:border-white/10 dark:text-white dark:has-[:checked]:bg-primary-500/10';
@endphp

<div
    data-merge-modal
    role="dialog"
    aria-modal="true"
    aria-labelledby="merge-title-{{ $contactId }}"
    x-data="{}"
    x-on:keydown.escape.window="$wire.cancelMerge()"
    wire:click.self="cancelMerge"
    class="fixed inset-0 z-50 flex bg-white lg:items-center lg:justify-center lg:bg-gray-950/50 lg:px-6 lg:pb-6 lg:pt-20 dark:bg-gray-900 lg:dark:bg-gray-950/70"
>
    <div class="flex h-full w-full flex-col bg-white lg:h-auto lg:max-h-full lg:max-w-3xl lg:rounded-xl lg:shadow-xl lg:ring-1 lg:ring-gray-950/5 dark:bg-gray-900 dark:lg:ring-white/10">
        <div class="flex shrink-0 items-center justify-between gap-2 border-b border-gray-200 py-1 pl-4 pr-2 dark:border-white/10">
            <h2 id="merge-title-{{ $contactId }}" class="text-base font-semibold text-gray-950 dark:text-white">Unir contatos</h2>
            <button type="button" wire:click="cancelMerge" aria-label="Fechar" title="Fechar" class="flex size-11 shrink-0 items-center justify-center rounded-lg text-gray-500 transition hover:bg-gray-100 hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-primary-600 lg:size-8 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-gray-200">
                <x-filament::icon icon="heroicon-m-x-mark" class="size-5" />
            </button>
        </div>

        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-4">
            @if ($mergeChoosing)
                @php($candidates = $this->mergeCandidates())

                @if ($mergeEmailId !== null)
                    <p class="text-sm text-gray-700 dark:text-gray-300">Este e-mail está em mais de um contato. Escolha com qual unir.</p>
                @else
                    <div>
                        <label for="merge-search-{{ $contactId }}" class="block text-xs font-medium text-gray-700 dark:text-gray-300">Buscar por nome ou telefone</label>
                        <input
                            id="merge-search-{{ $contactId }}"
                            type="search"
                            wire:model.live.debounce.300ms="mergeSearch"
                            x-init="$nextTick(() => $el.focus())"
                            placeholder="Nome ou telefone"
                            autocomplete="off"
                            maxlength="100"
                            class="mt-1 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/10 dark:bg-white/5 dark:text-white"
                        >
                    </div>
                @endif

                <ul class="space-y-2" data-merge-candidates>
                    @foreach ($candidates as $candidate)
                        <li wire:key="merge-candidate-{{ $candidate['id'] }}">
                            <button type="button" wire:click="chooseMerge({{ $candidate['id'] }})" class="flex min-h-11 w-full flex-col items-start rounded-lg border border-gray-200 px-3 py-2 text-left text-sm transition hover:border-primary-500 hover:bg-primary-50 dark:border-white/10 dark:hover:bg-primary-500/10">
                                <span class="font-medium text-gray-950 dark:text-white">{{ $candidate['name'] }}</span>
                                <span class="text-xs text-gray-600 dark:text-gray-400">{{ $candidate['phone'] }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>

                @if ($candidates === [] && $mergeEmailId === null)
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        {{ mb_strlen(trim($mergeSearch)) < 3 ? 'Digite pelo menos 3 letras ou números.' : 'Nenhum contato encontrado.' }}
                    </p>
                @endif
            @elseif ($sides !== [])
                <div class="grid grid-cols-1 gap-3 lg:grid-cols-2">
                    @foreach ($sides as $side)
                        <div wire:key="merge-side-{{ $side['id'] }}" data-merge-side class="min-w-0 space-y-0.5 rounded-lg border border-gray-200 p-3 text-sm dark:border-white/10">
                            <p class="break-words font-semibold text-gray-950 dark:text-white">{{ $side['name'] }}</p>
                            <p class="text-gray-950 dark:text-white">{{ $side['phone_label'] }}</p>
                            <p class="text-gray-700 dark:text-gray-300">{{ $side['status'] }}</p>
                            <p class="text-gray-700 dark:text-gray-300">{{ $side['history'] }}</p>
                            @foreach ($side['emails'] as $email)
                                <p class="break-all text-gray-700 dark:text-gray-300">{{ $email }}</p>
                            @endforeach
                        </div>
                    @endforeach
                </div>

                <fieldset class="space-y-2">
                    <legend class="mb-2 text-xs font-medium text-gray-700 dark:text-gray-300">Número principal</legend>
                    <div class="grid grid-cols-1 gap-2 lg:grid-cols-2">
                        @foreach ($sides as $side)
                            <label class="{{ $radio }}">
                                <input type="radio" name="merge-primary-{{ $contactId }}" value="{{ $side['phone'] }}" wire:model="mergePrimary" class="text-primary-600 focus:ring-primary-500">
                                <span>{{ $side['phone_label'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <fieldset class="space-y-2">
                    <legend class="mb-2 text-xs font-medium text-gray-700 dark:text-gray-300">O outro número é</legend>
                    <div class="grid grid-cols-1 gap-2 lg:grid-cols-2">
                        <label class="{{ $radio }}">
                            <input type="radio" name="merge-kind-{{ $contactId }}" value="previous" wire:model="mergeKind" class="text-primary-600 focus:ring-primary-500">
                            <span>Número antigo</span>
                        </label>
                        <label class="{{ $radio }}">
                            <input type="radio" name="merge-kind-{{ $contactId }}" value="other" wire:model="mergeKind" class="text-primary-600 focus:ring-primary-500">
                            <span>Outro número (usa os dois)</span>
                        </label>
                    </div>
                </fieldset>

                <div class="space-y-1 text-sm text-gray-700 dark:text-gray-300">
                    <p>Fica um contato só, com as conversas e os e-mails dos dois.</p>
                    <p>
                        @if ($mergeHasClient)
                            O telefone será corrigido no LaraTransfer.
                        @endif
                        <span class="font-semibold text-danger-700 dark:text-danger-400">Não dá para desfazer.</span>
                    </p>
                </div>
            @endif
        </div>

        <div class="flex shrink-0 flex-col-reverse gap-2 border-t border-gray-200 p-4 sm:flex-row sm:justify-end dark:border-white/10">
            <x-filament::button type="button" color="gray" wire:click="cancelMerge" class="min-h-11 lg:min-h-0">Cancelar</x-filament::button>
            @if (! $mergeChoosing && $sides !== [])
                <x-filament::button type="button" color="danger" wire:click="confirmMerge" wire:loading.attr="disabled" wire:target="confirmMerge" data-merge-confirm class="min-h-11 lg:min-h-0">Unir contatos</x-filament::button>
            @endif
        </div>
    </div>
</div>
