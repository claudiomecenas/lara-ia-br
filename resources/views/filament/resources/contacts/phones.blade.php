@php
    use App\Filament\Resources\Contacts\Schemas\ContactForm;
    use App\Support\ContactDuplicates;
    use App\Support\PhoneNormalizer;

    /** @var \App\Models\Contact|null $record */
    $record = $getRecord();
    $canMerge = ContactForm::canMerge();
    $rows = $record === null
        ? collect()
        : \App\Models\ContactPhone::query()->where('contact_id', $record->id)->latest('created_at')->latest('id')->get();
    $duplicates = $record === null ? [] : ContactDuplicates::byPhone($record);
    // Same texts as the client panel of the Chat; the merge window lives only there.
    $guidance = $canMerge ? 'Abra a conversa do contato para unir.' : 'Avise a gerência para unir os contatos.';
@endphp

<div class="space-y-3" data-contact-phones>
    @if ($record?->hasLaraTransferPhonePending())
        <div data-laratransfer-pending class="rounded-lg border border-warning-300 bg-warning-50 p-2.5 text-sm text-warning-800 dark:border-warning-500/40 dark:bg-warning-500/10 dark:text-warning-200">
            <p class="font-semibold">Telefone pendente no LaraTransfer</p>
            <p>{{ $record->laratransfer_phone_issue?->label() ?? 'Correção a caminho do LaraTransfer.' }}</p>
            @if ($canMerge)
                <button type="button" wire:click="retryLaraTransfer" wire:loading.attr="disabled" wire:target="retryLaraTransfer" class="text-xs font-semibold text-warning-800 underline dark:text-warning-200">Tentar de novo</button>
            @endif
        </div>
    @endif

    @foreach ($duplicates as $duplicate)
        <div wire:key="contact-duplicate-{{ $duplicate['reason'] }}-{{ $duplicate['contact_id'] }}" data-duplicate-alert="{{ $duplicate['reason'] }}" class="rounded-lg border border-danger-300 bg-danger-50 p-2.5 text-sm text-danger-700 dark:border-danger-500/40 dark:bg-danger-500/10 dark:text-danger-300">
            <p class="font-semibold">Possível duplicado</p>
            <p>{{ $duplicate['text'] }} {{ $guidance }}</p>
        </div>
    @endforeach

    @forelse ($rows as $row)
        <div wire:key="contact-phone-{{ $row->id }}" data-contact-phone class="flex flex-wrap items-center gap-2 text-sm">
            <span class="font-medium text-gray-950 dark:text-white">{{ PhoneNormalizer::format($row->phone) ?? $row->phone }}</span>
            <x-filament::badge size="sm" color="gray">{{ $row->kind->label() }}</x-filament::badge>
            @if ($canMerge)
                <button
                    type="button"
                    wire:click="removePhone({{ $row->id }})"
                    wire:confirm="Remover este número?"
                    class="text-xs font-semibold text-danger-600 hover:underline dark:text-danger-400"
                >Remover</button>
            @endif
        </div>
    @empty
        <p class="text-sm text-gray-500 dark:text-gray-400">Nenhum outro número.</p>
    @endforelse
</div>
