<?php

namespace App\Livewire;

use App\Filament\Pages\Chat;
use App\Livewire\Concerns\ListensOnTenantChannel;
use App\Models\ContactEmail;
use App\Support\EmailAlertCounter;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Mounted in the panel top bar: the emails the harvest flagged after a transfer, waiting for someone to check them.
 */
class EmailAlertsBell extends Component
{
    use ListensOnTenantChannel;

    private const int LISTED = 50;

    public int $count = 0;

    public function mount(): void
    {
        $this->recount();
    }

    #[On('echo-private:{tenantChannel},.conversation.changed')]
    #[On('lara-realtime-reconnected')]
    public function recount(): void
    {
        $this->count = EmailAlertCounter::count();
    }

    public function render(): View
    {
        $items = $this->count === 0 ? [] : EmailAlertCounter::query()
            ->with('contact')
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(self::LISTED)
            ->get()
            ->map(fn (ContactEmail $alert): array => [
                'name' => $alert->contact->name,
                'email' => $alert->email,
                'reason' => $alert->alert?->label() ?? '',
                'url' => Chat::getUrl(['conversa' => $alert->alert_conversation_id]),
            ])
            ->all();

        return view('livewire.email-alerts-bell', [
            'items' => $items,
            'more' => max(0, $this->count - self::LISTED),
        ]);
    }
}
