<?php

namespace App\Livewire;

use App\Filament\Pages\Chat;
use App\Livewire\Concerns\ListensOnTenantChannel;
use App\Models\Conversation;
use App\Support\AiReplyFailureCounter;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Mounted in the panel top bar next to the AI closures bell: the conversations the AI left without a reply.
 */
class AiReplyFailuresBell extends Component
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
        $this->count = AiReplyFailureCounter::count();
    }

    /**
     * "12 min", "3 h" or "2 dias": marks do not expire, so a wait can be long.
     */
    public static function waited(?CarbonInterface $since): string
    {
        $minutes = $since === null ? 0 : max(0, (int) $since->diffInMinutes(now()));

        return match (true) {
            $minutes < 60 => "{$minutes} min",
            $minutes < 24 * 60 => intdiv($minutes, 60).' h',
            default => ($days = intdiv($minutes, 24 * 60)).($days === 1 ? ' dia' : ' dias'),
        };
    }

    public function render(): View
    {
        $items = $this->count === 0 ? [] : Conversation::query()
            ->aiReplyFailed()
            ->with('contact')
            ->orderBy('awaiting_reply_since')
            ->orderBy('id')
            ->limit(self::LISTED)
            ->get()
            ->map(fn (Conversation $conversation): array => [
                'name' => $conversation->contact->name,
                'waiting' => self::waited($conversation->awaiting_reply_since ?? $conversation->ai_reply_failed_at),
                'url' => Chat::getUrl(['conversa' => $conversation->id]),
            ])
            ->all();

        return view('livewire.ai-reply-failures-bell', [
            'items' => $items,
            'more' => max(0, $this->count - self::LISTED),
        ]);
    }
}
