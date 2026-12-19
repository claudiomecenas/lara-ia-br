<?php

use App\Actions\Atendimento\ReopenConversation;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;

beforeEach(function () {
    $this->ai = Stage::factory()->handledByAi()->create(['position' => 0]);
    $this->human = Stage::factory()->create(['position' => 1]);
});

it('starts a new pending conversation in the first human stage and leaves the old one closed', function () {
    $actor = User::factory()->create(['name' => 'Felipe']);
    $contact = Contact::factory()->create();
    $closed = Conversation::factory()->for($contact)->closed()->create(['summary' => 'Resumo antigo']);
    $closedEvents = $closed->messages()->count();

    $new = app(ReopenConversation::class)->handle($closed, $actor);

    expect($new->id)->not->toBe($closed->id)
        ->and($new->contact_id)->toBe($contact->id)
        ->and($new->stage_id)->toBe($this->human->id)
        ->and($new->assigned_user_id)->toBeNull()
        ->and($new->isOpen())->toBeTrue()
        ->and($new->messages()->where('type', MessageType::Event)->latest('id')->value('body'))->toBe('Felipe reabriu o atendimento')
        ->and($closed->refresh()->isOpen())->toBeFalse()
        ->and($closed->summary)->toBe('Resumo antigo')
        ->and($closed->messages()->count())->toBe($closedEvents);
});

it('refuses to reopen an open conversation', function () {
    app(ReopenConversation::class)->handle(Conversation::factory()->create(), User::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'A conversa ainda está aberta');

it('refuses when the contact already has an open conversation', function () {
    $contact = Contact::factory()->create();
    $closed = Conversation::factory()->for($contact)->closed()->create();
    Conversation::factory()->for($contact)->create();

    app(ReopenConversation::class)->handle($closed, User::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'O contato já tem uma conversa aberta');

it('refuses without an active human stage', function () {
    $this->human->update(['is_active' => false]);

    app(ReopenConversation::class)->handle(Conversation::factory()->for($this->ai)->closed()->create(), User::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'Nenhuma etapa de atendimento humano ativa');

it('refuses to reopen a conversation of a trashed contact', function () {
    $contact = Contact::factory()->create();
    $closed = Conversation::factory()->for($contact)->closed()->create();
    $contact->delete();

    expect(fn () => app(ReopenConversation::class)->handle($closed, User::factory()->create()))
        ->toThrow(ConversationActionNotAllowed::class, 'Restaure o contato antes de abrir uma conversa');
});
