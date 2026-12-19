@php
    use App\Support\ContactEmails;
    use App\Support\LocalTime;

    /** @var \App\Models\Contact|null $record */
    $record = $getRecord();
    $primary = $record?->email === null ? null : ContactEmails::normalize($record->email);
    $rows = $record === null
        ? collect()
        : \App\Models\ContactEmail::query()->where('contact_id', $record->id)->whereNull('removed_at')->orderBy('id')->get();
@endphp

<div class="space-y-2" data-contact-emails>
    @forelse ($rows as $row)
        @php($pending = $row->alert !== null && $row->reviewed_at === null)
        <div wire:key="contact-email-{{ $row->id }}" data-contact-email class="flex flex-wrap items-center gap-2 text-sm">
            <span class="break-all font-medium text-gray-950 dark:text-white">{{ $row->email }}</span>
            @if ($row->email === $primary)
                <x-filament::badge size="sm" color="primary">Principal</x-filament::badge>
            @endif
            <x-filament::badge size="sm" color="gray">{{ $row->source->label() }}</x-filament::badge>
            @if ($pending)
                <x-filament::badge size="sm" color="danger">{{ $row->alert->label() }}</x-filament::badge>
            @endif
            <span class="text-xs text-gray-500 dark:text-gray-400">encontrado em {{ LocalTime::format($row->created_at, 'd/m/Y') }}</span>
            <button
                type="button"
                wire:click="removeEmail({{ $row->id }})"
                wire:confirm="Remover este e-mail?"
                class="text-xs font-semibold text-danger-600 hover:underline dark:text-danger-400"
            >Remover</button>
        </div>
    @empty
        <p class="text-sm text-gray-500 dark:text-gray-400">Nenhum e-mail no cadastro.</p>
    @endforelse
</div>
