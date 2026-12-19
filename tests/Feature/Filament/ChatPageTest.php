<?php

use App\Filament\Pages\Chat;
use App\Livewire\Chat\ConversationList;
use App\Livewire\Chat\ConversationThread;
use App\Models\Conversation;
use Livewire\Attributes\Url;
use Livewire\Livewire;

it('redirects guests to the login page', function () {
    $this->get('/admin/chat')->assertRedirect('/admin/login');
});

it('renders the list and the thread', function () {
    loginAsAttendant();

    $this->get('/admin/chat')->assertOk()->assertSee('Chat');

    Livewire::test(Chat::class)
        ->assertSeeLivewire(ConversationList::class)
        ->assertSeeLivewire(ConversationThread::class);
});

it('has no page heading, so the conversation gets the height, and keeps the name in the browser tab', function () {
    loginAsAttendant();

    $html = (string) $this->get('/admin/chat')->assertOk()->getContent();

    expect($html)->not->toContain('fi-header-heading')
        ->and($html)->toMatch('/<title>\s*Chat\s+-\s/');
});

it('reads the open conversation from the url', function () {
    loginAsAttendant();
    $conversation = Conversation::factory()->create();

    Livewire::withQueryParams(['conversa' => $conversation->id])
        ->test(Chat::class)
        ->assertSet('conversationId', $conversation->id);
});

it('switches conversation when one is selected in the list', function () {
    loginAsAttendant();
    $conversation = Conversation::factory()->create();

    Livewire::test(Chat::class)
        ->dispatch('conversation-selected', conversationId: $conversation->id)
        ->assertSet('conversationId', $conversation->id);
});

it('marks the list as the mobile panel when no conversation is selected', function () {
    loginAsAttendant();

    Livewire::test(Chat::class)
        ->assertSeeHtml('data-mobile-panel="list"')
        ->assertDontSeeHtml('data-chat-open');
});

it('marks the thread as the mobile panel when a conversation is selected', function () {
    loginAsAttendant();
    $conversation = Conversation::factory()->create();

    Livewire::test(Chat::class)
        ->dispatch('conversation-selected', conversationId: $conversation->id)
        ->assertSeeHtml('data-mobile-panel="thread"')
        ->assertSeeHtml('data-chat-open');
});

it('goes back to the list when the conversation is closed on the page', function () {
    loginAsAttendant();
    $conversation = Conversation::factory()->create();

    Livewire::withQueryParams(['conversa' => $conversation->id])
        ->test(Chat::class)
        ->dispatch('conversation-closed')
        ->assertSet('conversationId', null)
        ->assertSeeHtml('data-mobile-panel="list"');
});

it('keeps the list mounted while a conversation is open', function () {
    loginAsAttendant();
    $conversation = Conversation::factory()->create();

    Livewire::withQueryParams(['conversa' => $conversation->id])
        ->test(Chat::class)
        ->assertSeeLivewire(ConversationList::class)
        ->assertSeeLivewire(ConversationThread::class);
});

it('offers the way back from an open conversation', function () {
    loginAsAttendant();
    $conversation = Conversation::factory()->create();

    Livewire::test(ConversationThread::class, ['conversationId' => $conversation->id])
        ->assertSeeHtml('data-chat-back');
});

it('offers the way back even when the selected conversation does not exist', function () {
    loginAsAttendant();

    $this->get('/admin/chat?conversa=999999')->assertOk();

    Livewire::test(ConversationThread::class, ['conversationId' => 999999])
        ->assertSeeHtml('data-chat-back');
});

it('does not offer a way back when nothing is selected', function () {
    loginAsAttendant();

    Livewire::test(ConversationThread::class, ['conversationId' => null])
        ->assertDontSeeHtml('data-chat-back');
});

it('keeps each selected conversation in the browser history', function () {
    $attribute = (new ReflectionProperty(Chat::class, 'conversationId'))
        ->getAttributes(Url::class)[0]
        ->newInstance();

    expect($attribute->history)->toBeTrue()
        ->and($attribute->as)->toBe('conversa');
});
