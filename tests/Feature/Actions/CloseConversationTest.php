<?php

use App\Actions\Atendimento\CloseConversation;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\ClosingReason;
use App\Models\Conversation;
use App\Models\User;

function closeEvent(Conversation $conversation): ?string
{
    return $conversation->messages()->where('type', MessageType::Event)->latest('id')->value('body');
}

it('closes with reason, summary and actor, recording the reason in the event', function () {
    $actor = User::factory()->create(['name' => 'Claudio']);
    $reason = ClosingReason::factory()->create(['name' => 'Contratou']);
    $conversation = Conversation::factory()->assignedTo($actor)->create();

    app(CloseConversation::class)->handle($conversation, $actor, $reason, '  Fechou o pedido para o evento.  ');

    expect($conversation->isOpen())->toBeFalse()
        ->and($conversation->closing_reason_id)->toBe($reason->id)
        ->and($conversation->closed_by_user_id)->toBe($actor->id)
        ->and($conversation->summary)->toBe('Fechou o pedido para o evento.')
        ->and(closeEvent($conversation))->toBe('Claudio fechou a conversa: Contratou');
});

it('refuses to close a closed conversation', function () {
    app(CloseConversation::class)->handle(
        Conversation::factory()->closed()->create(),
        User::factory()->create(),
        ClosingReason::factory()->create(),
        'Resumo',
    );
})->throws(ConversationActionNotAllowed::class, 'A conversa já está fechada');

it('refuses an inactive reason', function () {
    app(CloseConversation::class)->handle(
        Conversation::factory()->create(),
        User::factory()->create(),
        ClosingReason::factory()->inactive()->create(),
        'Resumo',
    );
})->throws(ConversationActionNotAllowed::class, 'Motivo de fechamento inativo');

it('refuses an empty summary', function () {
    app(CloseConversation::class)->handle(
        Conversation::factory()->create(),
        User::factory()->create(),
        ClosingReason::factory()->create(),
        "   \n ",
    );
})->throws(ConversationActionNotAllowed::class, 'Informe o resumo do atendimento');

it('accepts a summary of exactly 2000 characters and refuses 2001', function () {
    $reason = ClosingReason::factory()->create();
    $actor = User::factory()->create();

    $ok = Conversation::factory()->create();
    app(CloseConversation::class)->handle($ok, $actor, $reason, str_repeat('a', 2000));
    expect($ok->isOpen())->toBeFalse();

    expect(fn () => app(CloseConversation::class)->handle(Conversation::factory()->create(), $actor, $reason, str_repeat('a', 2001)))
        ->toThrow(ConversationActionNotAllowed::class, 'O resumo pode ter no máximo 2000 caracteres');
});

it('does not close through a stale instance when another attendant closed it meanwhile', function () {
    $conversation = Conversation::factory()->create();
    $stale = Conversation::query()->findOrFail($conversation->id);
    $reason = ClosingReason::factory()->create();

    app(CloseConversation::class)->handle($conversation, User::factory()->create(), $reason, 'Primeiro');

    expect(fn () => app(CloseConversation::class)->handle($stale, User::factory()->create(), $reason, 'Segundo'))
        ->toThrow(ConversationActionNotAllowed::class);
    expect($conversation->refresh()->summary)->toBe('Primeiro');
});
