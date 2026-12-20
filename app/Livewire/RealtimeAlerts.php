<?php

namespace App\Livewire;

use App\Filament\Pages\Chat;
use App\Livewire\Concerns\ListensOnTenantChannel;
use App\Models\User;
use App\Support\AttentionCounter;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Mounted on every panel page: plays the alert sounds, shows browser notifications,
 * keeps the tab title counter and tracks the Reverb connection for the fallback polling.
 */
class RealtimeAlerts extends Component
{
    use ListensOnTenantChannel;

    public int $count = 0;

    /** @var list<int> */
    public array $stageIds = [];

    public function mount(): void
    {
        $this->recount();
    }

    #[On('echo-private:{tenantChannel},.message.received')]
    #[On('echo-private:{tenantChannel},.conversation.handed-off')]
    #[On('echo-private:{tenantChannel},.conversation.changed')]
    #[On('echo-private:{tenantChannel},.stages.changed')]
    #[On('lara-realtime-reconnected')]
    public function recount(): void
    {
        $user = $this->currentUser();
        $this->count = AttentionCounter::count($user);
        // A fresh instance: stageIds() is memoized per model.
        $this->stageIds = User::query()->findOrFail($user->id)->stageIds();
    }

    public function render(): View
    {
        $user = $this->currentUser();

        return view('livewire.realtime-alerts', [
            'userId' => $user->id,
            'stageIds' => $this->stageIds,
            'scope' => $user->notify_scope->value,
            'sound' => $user->sound_enabled,
            'browserNotifications' => $user->browser_notifications_enabled,
            'chatUrl' => Chat::getUrl(),
        ]);
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
