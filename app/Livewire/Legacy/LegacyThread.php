<?php

namespace App\Livewire\Legacy;

use App\Enums\Permission;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The messages of one JetSales legacy ticket, to read: oldest first, in pages, opening on the
 * last one. No reply and no action.
 *
 * @property-read LengthAwarePaginator<int, Message> $messages
 */
class LegacyThread extends Component
{
    use WithPagination;

    public const int PER_PAGE = 100;

    #[Locked]
    public int $conversationId;

    public function mount(int $conversationId): void
    {
        abort_unless(auth()->user()?->can(Permission::ViewLegacy->value) ?? false, 403);

        $this->conversationId = Conversation::legacyOnly()->findOrFail($conversationId)->id;

        $total = Message::query()->where('conversation_id', $this->conversationId)->count();
        $this->setPage(max(1, (int) ceil($total / self::PER_PAGE)));
    }

    /**
     * @return LengthAwarePaginator<int, Message>
     */
    #[Computed]
    public function messages(): LengthAwarePaginator
    {
        return Message::query()
            ->where('conversation_id', $this->conversationId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(self::PER_PAGE);
    }

    public function render(): View
    {
        abort_unless(auth()->user()?->can(Permission::ViewLegacy->value) ?? false, 403);

        return view('livewire.legacy.legacy-thread');
    }
}
