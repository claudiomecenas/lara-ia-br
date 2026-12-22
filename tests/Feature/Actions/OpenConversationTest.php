<?php

use App\Actions\Atendimento\OpenConversation;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;

it('opens a conversation at the end of the stage with an event', function () {
    $stage = Stage::factory()->create();
    Conversation::factory()->for($stage)->create(['position' => 0]);
    $contact = Contact::factory()->create();

    $conversation = app(OpenConversation::class)->handle($contact, $stage);

    expect($conversation->contact_id)->toBe($contact->id)
        ->and($conversation->stage_id)->toBe($stage->id)
        ->and($conversation->assigned_user_id)->toBeNull()
        ->and($conversation->isOpen())->toBeTrue()
        ->and($conversation->position)->toBe(1)
        ->and($conversation->unread_count)->toBe(0)
        ->and($conversation->messages()->where('type', MessageType::Event)->value('body'))->toBe('Conversa aberta');
});

it('opens a new conversation for a contact whose previous one is closed', function () {
    $contact = Contact::factory()->create();
    $closed = Conversation::factory()->for($contact)->closed()->create();

    $conversation = app(OpenConversation::class)->handle($contact, Stage::factory()->create());

    expect($conversation->id)->not->toBe($closed->id)
        ->and($closed->refresh()->isOpen())->toBeFalse()
        ->and(Conversation::previousOf($conversation)->pluck('id')->all())->toBe([$closed->id]);
});

it('refuses to open when the contact already has an open conversation', function () {
    $contact = Contact::factory()->create();
    Conversation::factory()->for($contact)->create();

    app(OpenConversation::class)->handle($contact, Stage::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'O contato já tem uma conversa aberta');

it('refuses to open a conversation for a trashed contact', function () {
    $contact = Contact::factory()->create();
    $contact->delete();

    expect(fn () => app(OpenConversation::class)->handle($contact, Stage::factory()->create()))
        ->toThrow(ConversationActionNotAllowed::class, 'Restaure o contato antes de abrir uma conversa');

    expect(Conversation::query()->count())->toBe(0);
});

it('refuses to open a conversation in the stage of the AI while the AI is stopped', function () {
    turnAiOff();
    $contact = Contact::factory()->create();

    expect(fn () => app(OpenConversation::class)->handle($contact, Stage::factory()->handledByAi()->create(), stageChosenByTeam: true))
        ->toThrow(ConversationActionNotAllowed::class, 'A IA está parada');
    expect(Conversation::query()->where('contact_id', $contact->id)->exists())->toBeFalse();

    expect(app(OpenConversation::class)->handle($contact, Stage::factory()->create(), stageChosenByTeam: true)->isOpen())->toBeTrue();
});

it('opens a conversation in the stage of the AI while the AI answers, or when the stage is not the team\'s pick', function () {
    $stage = Stage::factory()->handledByAi()->create();

    turnAiOn();
    expect(app(OpenConversation::class)->handle(Contact::factory()->create(), $stage, stageChosenByTeam: true)->stage_id)->toBe($stage->id);

    turnAiOff();
    expect(app(OpenConversation::class)->handle(Contact::factory()->create(), $stage)->stage_id)->toBe($stage->id);
});
