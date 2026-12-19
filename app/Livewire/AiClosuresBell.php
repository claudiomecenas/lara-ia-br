<?php

namespace App\Livewire;

use App\Filament\Pages\Chat;
use App\Livewire\Chat\ConversationList;
use App\Support\AiClosureCounter;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Mounted in the panel top bar: shows how many conversations closed by the AI nobody has reviewed yet.
 */
class AiClosuresBell extends Component
{
    public int $count = 0;

    public function mount(): void
    {
        $this->recount();
    }

    #[On('echo-private:atendimento,.conversation.closed-by-ai')]
    #[On('echo-private:atendimento,.conversation.changed')]
    #[On('lara-realtime-reconnected')]
    public function recount(): void
    {
        $this->count = AiClosureCounter::count();
    }

    public function render(): View
    {
        return view('livewire.ai-closures-bell', [
            'chatUrl' => Chat::getUrl(['aba' => 'fechados', 'fechadas' => ConversationList::CLOSED_BY_AI]),
        ]);
    }
}
