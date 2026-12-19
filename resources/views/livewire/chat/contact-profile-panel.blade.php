@php
    /** @var \App\Livewire\Chat\ContactProfilePanel $this */
    $contact = $this->contact;
    $areaUf = \App\Support\BrazilianStates::fromPhone($contact->phone);
    $label = 'block text-xs font-medium text-gray-700 dark:text-gray-300';
    $input = 'mt-1 block w-full rounded-lg border-gray-300 bg-white text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/10 dark:bg-white/5 dark:text-white';
    $link = 'inline-flex min-h-11 items-center text-xs font-semibold lg:min-h-0';
    $canMerge = $this->canMerge();
    $duplicates = collect($this->duplicates);
    $emailDuplicates = $duplicates->where('reason', 'email')->keyBy('email_id');
    $phoneDuplicates = $duplicates->where('reason', '!=', 'email');
    $guidance = 'Avise a gerência para unir os contatos.';
    $mergeButton = 'É a mesma pessoa: unir contatos';
@endphp

{{-- Emails change at once; the fields below wait for "Salvar". --}}
<div class="min-h-0 flex-1 space-y-5 overflow-y-auto p-4" data-profile-body>
    @if ($contact->hasLaraTransferPhonePending())
        <div data-laratransfer-pending class="rounded-lg border border-warning-300 bg-warning-50 p-2.5 text-xs text-warning-800 dark:border-warning-500/40 dark:bg-warning-500/10 dark:text-warning-200">
            <p class="font-semibold">Telefone pendente no LaraTransfer</p>
            <p>{{ $contact->laratransfer_phone_issue?->label() ?? 'Correção a caminho do LaraTransfer.' }}</p>
            @if ($canMerge)
                <button type="button" wire:click="retryLaraTransfer" wire:loading.attr="disabled" wire:target="retryLaraTransfer" class="{{ $link }} text-warning-800 underline dark:text-warning-200">Tentar de novo</button>
            @endif
        </div>
    @endif

    @foreach ($phoneDuplicates as $duplicate)
        <div wire:key="profile-duplicate-{{ $duplicate['reason'] }}-{{ $duplicate['contact_id'] }}" data-duplicate-alert="{{ $duplicate['reason'] }}" class="rounded-lg border border-danger-300 bg-danger-50 p-2.5 text-xs text-danger-700 dark:border-danger-500/40 dark:bg-danger-500/10 dark:text-danger-300">
            <p class="font-semibold">Possível duplicado</p>
            <p>{{ $duplicate['text'] }} @unless ($canMerge){{ $guidance }}@endunless</p>
            @if ($canMerge)
                <button type="button" wire:click="openMerge({{ $duplicate['contact_id'] }})" class="{{ $link }} text-danger-700 underline dark:text-danger-300">{{ $mergeButton }}</button>
            @endif
        </div>
    @endforeach

    <section class="space-y-3">
        <div>
            <label for="profile-name-{{ $contactId }}" class="{{ $label }}">Nome</label>
            <input id="profile-name-{{ $contactId }}" type="text" wire:model="form.name" maxlength="150" class="{{ $input }}">
        </div>
        <div>
            <span class="{{ $label }}">Telefone</span>
            <p class="mt-1 text-sm text-gray-950 dark:text-white">{{ $contact->phone }}</p>
        </div>
    </section>

    @include('livewire.chat.partials.other-phones')

    <section class="space-y-2" aria-labelledby="profile-emails-{{ $contactId }}">
        <h3 id="profile-emails-{{ $contactId }}" class="text-sm font-semibold text-gray-950 dark:text-white">E-mails</h3>

        @forelse ($this->rows as $row)
            <div
                wire:key="profile-email-{{ $row['id'] }}"
                data-profile-email
                x-data="{ confirming: false }"
                @class([
                    'rounded-lg border p-2.5 text-sm',
                    'border-danger-300 bg-danger-50 dark:border-danger-500/40 dark:bg-danger-500/10' => $row['pending'],
                    'border-gray-200 dark:border-white/10' => ! $row['pending'],
                ])
            >
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="min-w-0 break-all font-medium text-gray-950 dark:text-white">{{ $row['email'] }}</span>
                    @if ($row['primary'])
                        <x-filament::badge size="sm" color="primary">Principal</x-filament::badge>
                    @endif
                    <x-filament::badge size="sm" color="gray">{{ $row['source'] }}</x-filament::badge>
                </div>

                @if ($row['pending'])
                    @php($emailDuplicate = $emailDuplicates->get($row['id']))
                    <div data-email-alert="{{ $row['alert'] }}" @if ($emailDuplicate !== null) data-duplicate-alert="email" @endif class="mt-2 border-l-4 border-danger-500 pl-2 text-xs text-danger-700 dark:text-danger-300">
                        <p class="font-semibold">{{ $row['alert_label'] }}</p>
                        @if ($row['other_owner'] !== null)
                            <p>Também está no cadastro de {{ $row['other_owner'] }}. @if ($emailDuplicate !== null && ! $canMerge){{ $guidance }}@endif</p>
                        @endif
                        @if ($emailDuplicate !== null && $canMerge)
                            <button type="button" wire:click="openMergeForEmail({{ $row['id'] }})" class="{{ $link }} text-danger-700 underline dark:text-danger-300">{{ $mergeButton }}</button>
                        @endif
                    </div>
                @endif

                <div class="mt-1.5 flex flex-wrap items-center gap-x-4" x-show="! confirming">
                    @if ($row['pending'] && $row['alert'] === \App\Enums\ContactEmailAlert::SuspectedTypo->value)
                        @if ($row['suggestion'] !== null)
                            <button type="button" wire:click="fixTypo({{ $row['id'] }})" class="{{ $link }} text-primary-600 hover:underline dark:text-primary-400">Corrigir para {{ $row['suggestion'] }}</button>
                        @endif
                        <button type="button" wire:click="review({{ $row['id'] }})" class="{{ $link }} text-gray-700 hover:underline dark:text-gray-300">Está certo</button>
                    @elseif ($row['pending'])
                        <button type="button" wire:click="review({{ $row['id'] }})" class="{{ $link }} text-gray-700 hover:underline dark:text-gray-300">Ciente</button>
                    @elseif ($row['active'] && ! $row['primary'])
                        <button type="button" wire:click="makePrimary({{ $row['id'] }})" class="{{ $link }} text-primary-600 hover:underline dark:text-primary-400">Tornar principal</button>
                    @endif
                    <button type="button" x-on:click="confirming = true" class="{{ $link }} text-danger-600 hover:underline dark:text-danger-400">Remover</button>
                </div>
                <div class="mt-1.5 flex flex-wrap items-center gap-x-4" x-cloak x-show="confirming">
                    <span class="text-xs text-gray-700 dark:text-gray-300">Remover este e-mail?</span>
                    <button type="button" wire:click="removeEmail({{ $row['id'] }})" class="{{ $link }} text-danger-600 hover:underline dark:text-danger-400">Sim, remover</button>
                    <button type="button" x-on:click="confirming = false" class="{{ $link }} text-gray-700 hover:underline dark:text-gray-300">Não</button>
                </div>
            </div>
        @empty
            <p class="text-xs text-gray-500 dark:text-gray-400">Nenhum e-mail no cadastro.</p>
        @endforelse

        <form wire:submit="addEmail" class="flex items-start gap-2">
            <div class="min-w-0 flex-1">
                <label for="profile-new-email-{{ $contactId }}" class="sr-only">Acrescentar e-mail</label>
                <input id="profile-new-email-{{ $contactId }}" type="email" wire:model="newEmail" placeholder="Acrescentar e-mail" maxlength="255" class="{{ $input }} mt-0">
                @error('newEmail')
                    <p class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                @enderror
            </div>
            <x-filament::button type="submit" color="gray" size="sm" class="min-h-11 lg:min-h-0 lg:mt-1">Acrescentar</x-filament::button>
        </form>
    </section>

    <form wire:submit="save" class="space-y-3">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
                <label for="profile-uf-{{ $contactId }}" class="{{ $label }}">UF</label>
                <select id="profile-uf-{{ $contactId }}" wire:model="form.uf" class="{{ $input }}">
                    <option value="">Pelo DDD ({{ $areaUf ?? '—' }})</option>
                    @foreach (\App\Support\BrazilianStates::all() as $code => $name)
                        <option value="{{ $code }}">{{ $code }} · {{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="profile-city-{{ $contactId }}" class="{{ $label }}">Cidade</label>
                <input id="profile-city-{{ $contactId }}" type="text" wire:model="form.city" maxlength="120" class="{{ $input }}">
            </div>
            <div>
                <label for="profile-type-{{ $contactId }}" class="{{ $label }}">Tipo</label>
                <select id="profile-type-{{ $contactId }}" wire:model="form.person_type" class="{{ $input }}">
                    <option value="">Não informado</option>
                    @foreach (\App\Enums\ContactPersonType::cases() as $type)
                        <option value="{{ $type->value }}">{{ $type->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="profile-birthday-{{ $contactId }}" class="{{ $label }}">Aniversário</label>
                <input id="profile-birthday-{{ $contactId }}" type="date" wire:model="form.birthday" max="{{ \App\Support\LocalTime::now()->format('Y-m-d') }}" class="{{ $input }}">
            </div>
            <div class="sm:col-span-2">
                <label for="profile-consent-{{ $contactId }}" class="{{ $label }}">Aceita receber ofertas</label>
                <select id="profile-consent-{{ $contactId }}" wire:model="form.marketing_consent" class="{{ $input }}">
                    @foreach (\App\Enums\MarketingConsent::cases() as $consent)
                        <option value="{{ $consent->value }}">{{ $consent->label() }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="flex justify-end">
            <x-filament::button type="submit" class="min-h-11 lg:min-h-0" wire:loading.attr="disabled" wire:target="save">Salvar</x-filament::button>
        </div>
    </form>

    @if ($canMerge)
        <div class="border-t border-gray-200 pt-4 dark:border-white/10">
            <x-filament::button type="button" color="gray" size="sm" icon="heroicon-m-arrows-pointing-in" wire:click="openMerge" data-merge-open class="min-h-11 w-full lg:min-h-0 lg:w-auto">Unir com outro contato</x-filament::button>
        </div>
    @endif

    @if ($mergeWithId !== null || $mergeChoosing)
        @include('livewire.chat.partials.merge-contacts')
    @endif
</div>
