<?php

use App\Actions\Legacy\PromoteLegacyConversations;
use App\Filament\Resources\Conversations\Pages\EditConversation;
use App\Filament\Resources\Conversations\Pages\ListConversations;
use App\Filament\Resources\LegacyConversations\Pages\ListLegacyConversations;
use App\Filament\Resources\LegacyConversations\Pages\ViewLegacyConversation;
use App\Http\Resources\Integrations\ConversationStateResource;
use App\Livewire\Chat\ConversationList;
use App\Livewire\Chat\ConversationThread;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use Livewire\Livewire;

/**
 * A closed conversation whose stage was deleted: it stays in the history, without a stage.
 */
beforeEach(function () {
    $this->me = loginAsManager();
    $this->removed = Stage::factory()->create(['name' => 'REMOVIDA']);
    $this->contact = Contact::factory()->create(['name' => 'Mariana Exemplo']);
    $this->closed = Conversation::factory()->for($this->removed)->for($this->contact)->closed()->create();
    $this->legacy = Conversation::factory()->legacy()->for($this->removed)->for($this->contact)
        ->create(['jetsales_status' => 'open', 'opened_at' => now()->subDays(3), 'closed_at' => now()->subDays(2)]);
    $this->removed->delete();
});

it('opens the closed conversation in the Chat saying it has no stage', function () {
    Livewire::test(ConversationThread::class, ['conversationId' => $this->closed->id])
        ->assertOk()
        ->assertSee('Mariana Exemplo')
        ->assertSee('Sem etapa')
        ->assertDontSee('REMOVIDA');
});

it('lists the closed conversation in Fechados of the Chat', function () {
    Livewire::test(ConversationList::class)
        ->call('setTab', 'fechados')
        ->assertOk()
        ->assertSee('Mariana Exemplo');
});

it('shows the legacy without a stage in the history of the contact', function () {
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->create();

    Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->call('toggleHistory')
        ->assertOk()
        ->assertSee('Legado · JetSales')
        ->assertSee('Sem etapa');
});

it('lists the conversation without a stage in Conversas', function () {
    Livewire::test(ListConversations::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$this->closed])
        ->assertSee('Sem etapa');
});

it('lists and opens the legacy without a stage in the Legado menu', function () {
    Livewire::test(ListLegacyConversations::class)->assertOk()->assertSee('Sem etapa');
    Livewire::test(ViewLegacyConversation::class, ['record' => $this->legacy->id])->assertOk()->assertSee('Sem etapa');
});

it('gives the integration a null stage and never says the conversation is with the AI', function () {
    $summary = ConversationStateResource::summary($this->closed->fresh());

    expect($summary['stage'])->toBeNull()
        ->and($summary['closed'])->toBeTrue()
        ->and($summary['with_ai'])->toBeFalse()
        ->and($this->closed->fresh()->isHandledByAi())->toBeFalse();
});

it('keeps in the legacy the ticket whose stage was deleted, instead of taking it to the board', function () {
    $report = app(PromoteLegacyConversations::class)->handle(false);

    $legacy = Conversation::withLegacy()->findOrFail($this->legacy->id);

    expect($report->promoted)->toBe(0)
        ->and($report->kept)->toBe(['no_stage' => 1])
        ->and($legacy->is_legacy)->toBeTrue()
        ->and($legacy->isOpen())->toBeFalse();
});

it('saves the conversation without a stage in Conversas without asking for one', function () {
    Livewire::test(EditConversation::class, ['record' => $this->closed->getRouteKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->closed->fresh()->stage_id)->toBeNull();
});
