@php
    /** @var \App\Livewire\Chat\ConversationThread $this */
    // The customer profile button, beside the phone. The dot reminds to ask for an email (amber) or
    // warns of an email alert still waiting (red, wins). No button where the contact has no profile.
    $dot = $this->profileDot;
    $dotLabel = match ($dot) {
        'alert' => ' (e-mail em alerta)',
        'missing' => ' (sem e-mail)',
        default => '',
    };
    $mobile ??= false;
@endphp

@if ($dot !== false)
    <button
        type="button"
        wire:click="toggleProfile"
        data-profile-toggle
        title="Cadastro do cliente"
        aria-label="Cadastro do cliente{{ $dotLabel }}"
        aria-pressed="{{ $this->profileOpen ? 'true' : 'false' }}"
        @class([
            'relative inline-flex shrink-0 items-center justify-center rounded-md transition focus-visible:ring-2 focus-visible:ring-primary-600',
            'min-h-11 gap-2 px-1 text-sm font-medium' => $mobile,
            '-my-1 size-6' => ! $mobile,
            'bg-primary-50 text-primary-700 dark:bg-primary-500/10 dark:text-primary-300' => $this->profileOpen,
            'text-gray-500 hover:bg-gray-100 hover:text-gray-700 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-gray-200' => ! $this->profileOpen,
        ])
    >
        <span class="relative inline-flex">
            <x-filament::icon icon="heroicon-o-identification" @class(['size-6' => $mobile, 'size-4' => ! $mobile]) />
            @if ($dot !== null)
                <span
                    data-profile-dot="{{ $dot }}"
                    @class([
                        'absolute -right-1 top-0 size-2 rounded-full ring-2 ring-white dark:ring-gray-900',
                        'bg-danger-500' => $dot === 'alert',
                        'bg-warning-500' => $dot === 'missing',
                    ])
                    aria-hidden="true"
                ></span>
            @endif
        </span>
        @if ($mobile)
            <span>Cadastro do cliente</span>
        @endif
    </button>
@endif
