{{-- "Outros números" of the client panel: old numbers and other numbers of the same person. Adding and
     removing need the merge permission. Uses $contactId, $canMerge, $label, $input and $link of the panel. --}}
<section class="space-y-2" data-other-phones aria-labelledby="profile-phones-{{ $contactId }}">
    <h3 id="profile-phones-{{ $contactId }}" class="text-sm font-semibold text-gray-950 dark:text-white">Outros números</h3>

    @forelse ($this->otherPhones as $phone)
        <div wire:key="profile-phone-{{ $phone['id'] }}" data-other-phone x-data="{ confirming: false }" class="rounded-lg border border-gray-200 p-2.5 text-sm dark:border-white/10">
            <div class="flex flex-wrap items-center gap-1.5">
                <span class="font-medium text-gray-950 dark:text-white">{{ $phone['phone'] }}</span>
                <x-filament::badge size="sm" color="gray">{{ $phone['kind'] }}</x-filament::badge>
            </div>

            @if ($canMerge)
                <div class="mt-1.5 flex flex-wrap items-center gap-x-4" x-show="! confirming">
                    <button type="button" x-on:click="confirming = true" class="{{ $link }} text-danger-600 hover:underline dark:text-danger-400">Remover</button>
                </div>
                <div class="mt-1.5 flex flex-wrap items-center gap-x-4" x-cloak x-show="confirming">
                    <span class="text-xs text-gray-700 dark:text-gray-300">Remover este número?</span>
                    <button type="button" wire:click="removePhone({{ $phone['id'] }})" class="{{ $link }} text-danger-600 hover:underline dark:text-danger-400">Sim, remover</button>
                    <button type="button" x-on:click="confirming = false" class="{{ $link }} text-gray-700 hover:underline dark:text-gray-300">Não</button>
                </div>
            @endif
        </div>
    @empty
        <p class="text-xs text-gray-500 dark:text-gray-400">Nenhum outro número.</p>
    @endforelse

    @if ($canMerge)
        <form wire:submit="addPhone" class="space-y-2">
            <div class="flex flex-col gap-2 sm:flex-row">
                <div class="min-w-0 flex-1">
                    <label for="profile-new-phone-{{ $contactId }}" class="sr-only">Acrescentar número</label>
                    <input id="profile-new-phone-{{ $contactId }}" type="tel" wire:model="newPhone" placeholder="Novo número" maxlength="30" class="{{ $input }} mt-0">
                </div>
                <div class="sm:w-44">
                    <label for="profile-new-phone-kind-{{ $contactId }}" class="sr-only">O número é</label>
                    <select id="profile-new-phone-kind-{{ $contactId }}" wire:model="newPhoneKind" class="{{ $input }} mt-0">
                        @foreach (\App\Enums\ContactPhoneKind::cases() as $kind)
                            <option value="{{ $kind->value }}">{{ $kind->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <x-filament::button type="submit" color="gray" size="sm" class="min-h-11 lg:min-h-0" wire:loading.attr="disabled" wire:target="addPhone">Acrescentar</x-filament::button>
            </div>
            @error('newPhone')
                <p class="text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
            @enderror
        </form>
    @endif
</section>
