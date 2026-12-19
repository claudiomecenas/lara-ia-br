<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

class Chat extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleOvalLeftEllipsis;

    protected static ?string $navigationLabel = 'Chat';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Chat';

    protected static ?string $slug = 'chat';

    protected string $view = 'filament.pages.chat';

    /** Each selected conversation is a browser history entry, so the device's back button returns to the list. */
    #[Url(as: 'conversa', history: true)]
    public ?int $conversationId = null;

    /**
     * No heading on the page: the menu and the browser tab already say where the person is, and
     * the conversation uses the height.
     */
    public function getHeading(): string
    {
        return '';
    }

    #[On('conversation-selected')]
    public function selectConversation(int $conversationId): void
    {
        $this->conversationId = $conversationId;
    }

    /**
     * The way back on phones, where the list and the thread take the screen one at a time.
     */
    #[On('conversation-closed')]
    public function closeConversation(): void
    {
        $this->conversationId = null;
    }
}
