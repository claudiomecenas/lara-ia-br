<?php

use App\Actions\Atendimento\AcceptConversation;
use App\Actions\Atendimento\ReturnConversation;
use App\Actions\Atendimento\TransferConversation;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;

function lastEventBody(Conversation $conversation): ?string
{
    return $conversation->messages()->where('type', MessageType::Event)->latest('id')->value('body');
}

it('accepts a pending conversation', function () {
    $user = User::factory()->create(['name' => 'Ingrid']);
    $conversation = Conversation::factory()->create();

    app(AcceptConversation::class)->handle($conversation, $user);

    expect($conversation->assigned_user_id)->toBe($user->id)
        ->and(lastEventBody($conversation))->toBe('Ingrid aceitou o atendimento');
});

it('refuses to accept a conversation that is not pending', function () {
    $conversation = Conversation::factory()->assignedTo(User::factory()->create())->create();

    app(AcceptConversation::class)->handle($conversation, User::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'Só conversas pendentes podem ser aceitas');

it('does not let a stale screen steal a conversation another attendant accepted', function () {
    $conversation = Conversation::factory()->create();
    $stale = Conversation::query()->findOrFail($conversation->id);
    $first = User::factory()->create();

    app(AcceptConversation::class)->handle($conversation, $first);

    expect(fn () => app(AcceptConversation::class)->handle($stale, User::factory()->create()))
        ->toThrow(ConversationActionNotAllowed::class);
    expect($conversation->refresh()->assigned_user_id)->toBe($first->id);
});

it('returns a conversation to pending', function () {
    $conversation = Conversation::factory()->assignedTo(User::factory()->create())->create();
    $actor = User::factory()->create(['name' => 'Felipe']);

    app(ReturnConversation::class)->handle($conversation, $actor);

    expect($conversation->assigned_user_id)->toBeNull()
        ->and(lastEventBody($conversation))->toBe('Felipe devolveu a conversa para Pendentes');
});

it('refuses to return a conversation without attendant', function () {
    app(ReturnConversation::class)->handle(Conversation::factory()->create(), User::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'A conversa não tem atendente');

it('hands a conversation over between attendants', function () {
    $from = User::factory()->create(['name' => 'Ingrid']);
    $to = User::factory()->create(['name' => 'Felipe']);
    $conversation = Conversation::factory()->assignedTo($from)->create();

    app(TransferConversation::class)->handle($conversation, $from, $to);

    expect($conversation->assigned_user_id)->toBe($to->id)
        ->and(lastEventBody($conversation))->toBe('Atendimento transferido de Ingrid para Felipe');
});

it('assigns a pending conversation through transfer', function () {
    $to = User::factory()->create(['name' => 'Aliah']);
    $conversation = Conversation::factory()->create();

    app(TransferConversation::class)->handle($conversation, $to, $to);

    expect(lastEventBody($conversation))->toBe('Atendimento atribuído a Aliah');
});

it('refuses to transfer to the current attendant', function () {
    $user = User::factory()->create();
    $conversation = Conversation::factory()->assignedTo($user)->create();

    app(TransferConversation::class)->handle($conversation, $user, $user);
})->throws(ConversationActionNotAllowed::class, 'A conversa já está com este atendente');

it('refuses to transfer a conversation that is with the ai', function () {
    $conversation = Conversation::factory()->for(Stage::factory()->handledByAi())->create();

    app(TransferConversation::class)->handle($conversation, User::factory()->create(), User::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'Esta conversa não pode ser transferida');
