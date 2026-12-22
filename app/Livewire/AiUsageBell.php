<?php

namespace App\Livewire;

use App\Livewire\Concerns\ListensOnTenantChannel;
use App\Models\Setting;
use App\Support\Ai\AiUsageMeter;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Mounted in the panel top bar: how much of the monthly cap the AI used, from 80% on, for who the policy lets see
 * it. Every render reads the usage again, so nothing of it travels in the state of the component.
 */
class AiUsageBell extends Component
{
    use ListensOnTenantChannel;

    #[On('echo-private:{tenantChannel},.conversation.changed')]
    #[On('lara-realtime-reconnected')]
    public function refreshUsage(): void
    {
        // Being called is enough: the render that follows reads the usage.
    }

    public function render(): View
    {
        $usage = auth()->user()?->can('viewAiUsage', Setting::class) ? AiUsageMeter::current() : null;

        return view('livewire.ai-usage-bell', [
            'usage' => $usage?->isWarning() ? $usage : null,
        ]);
    }
}
