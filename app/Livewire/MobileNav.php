<?php

namespace App\Livewire;

use App\Filament\Pages\Atendimento;
use App\Filament\Pages\Chat;
use App\Filament\Resources\Contacts\ContactResource;
use App\Livewire\Concerns\ListensOnTenantChannel;
use App\Models\Contact;
use App\Models\User;
use App\Support\PendingCounter;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The bottom navigation bar of the panel on phones (below lg): the places an attendant lives in,
 * one thumb away, plus the way into the full menu.
 *
 * @property-read int $pendingCount
 */
class MobileNav extends Component
{
    use ListensOnTenantChannel;

    /** Which item is the page being shown; decided at mount, while the request is still the page's. */
    #[Locked]
    public string $current = '';

    public function mount(): void
    {
        $this->current = match (true) {
            request()->routeIs(Atendimento::getRouteName()) => 'atendimento',
            request()->routeIs(Chat::getRouteName()) => 'chat',
            request()->routeIs(ContactResource::getRouteBaseName().'.*') => 'contatos',
            default => '',
        };
    }

    #[Computed]
    public function pendingCount(): int
    {
        $user = auth()->user();

        return $user instanceof User ? PendingCounter::count($user) : 0;
    }

    #[On('echo-private:{tenantChannel},.conversation.changed')]
    #[On('echo-private:{tenantChannel},.stages.changed')]
    #[On('lara-realtime-reconnected')]
    #[On('conversation-updated')]
    public function refreshCounts(): void
    {
        unset($this->pendingCount);
    }

    public function render(): View
    {
        $user = auth()->user();

        return view('livewire.mobile-nav', [
            'items' => array_filter([
                ['key' => 'atendimento', 'label' => 'Atendimento', 'url' => Atendimento::getUrl(), 'icon' => 'heroicon-o-chat-bubble-left-right'],
                ['key' => 'chat', 'label' => 'Chat', 'url' => Chat::getUrl(), 'icon' => 'heroicon-o-chat-bubble-oval-left-ellipsis'],
                $user instanceof User && $user->can('viewAny', Contact::class)
                    ? ['key' => 'contatos', 'label' => 'Contatos', 'url' => ContactResource::getUrl(), 'icon' => 'heroicon-o-users']
                    : null,
            ]),
        ]);
    }
}
