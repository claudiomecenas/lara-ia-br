<?php

use App\Actions\Atendimento\CloseConversation;
use App\Actions\Atendimento\PinConversation;
use App\Actions\Atendimento\UnpinConversation;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\ClosingReason;
use App\Models\Conversation;
use App\Models\User;
use Carbon\CarbonImmutable;

function pinEvent(Conversation $conversation): ?string
{
    return $conversation->messages()->where('type', MessageType::Event)->latest('id')->value('body');
}

it('pins for the whole team, recording who and the event, without counting as activity', function () {
    CarbonImmutable::setTestNow('2026-11-16 12:00:00');
    $actor = User::factory()->create(['name' => 'Aliah']);
    $conversation = Conversation::factory()->create([
        'awaiting_reply_since' => now()->subHour(),
        'last_message_at' => now()->subHours(2),
        'unread_count' => 3,
    ]);

    app(PinConversation::class)->handle($conversation, $actor);

    expect($conversation->isPinned())->toBeTrue()
        ->and($conversation->pinned_at?->toDateTimeString())->toBe('2026-11-16 12:00:00')
        ->and($conversation->pinned_by_user_id)->toBe($actor->id)
        ->and(pinEvent($conversation))->toBe('Aliah fixou a conversa')
        ->and($conversation->awaiting_reply_since?->toDateTimeString())->toBe('2026-11-16 11:00:00')
        ->and($conversation->last_message_at?->toDateTimeString())->toBe('2026-11-16 10:00:00')
        ->and($conversation->unread_count)->toBe(3);

    CarbonImmutable::setTestNow();
});

it('refuses to pin a closed conversation', function () {
    app(PinConversation::class)->handle(Conversation::factory()->closed()->create(), User::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'A conversa já está fechada');

it('refuses to pin a pinned conversation and keeps who pinned first', function () {
    $first = User::factory()->create();
    $conversation = Conversation::factory()->pinnedBy($first)->create();

    expect(fn () => app(PinConversation::class)->handle($conversation, User::factory()->create()))
        ->toThrow(ConversationActionNotAllowed::class, 'A conversa já está fixada');

    expect($conversation->fresh()?->pinned_by_user_id)->toBe($first->id);
});

it('lets who pinned unpin, recording the event', function () {
    $actor = User::factory()->create(['name' => 'Aliah']);
    $conversation = Conversation::factory()->pinnedBy($actor)->create();

    app(UnpinConversation::class)->handle($conversation, $actor);

    expect($conversation->isPinned())->toBeFalse()
        ->and($conversation->pinned_at)->toBeNull()
        ->and($conversation->pinned_by_user_id)->toBeNull()
        ->and(pinEvent($conversation))->toBe('Aliah desafixou a conversa');
});

it('refuses to unpin what someone else pinned', function () {
    loginAsAttendant();
    $conversation = Conversation::factory()->pinnedBy(User::factory()->create())->create();

    expect(fn () => app(UnpinConversation::class)->handle($conversation, loginAsAttendant()))
        ->toThrow(ConversationActionNotAllowed::class, 'Só quem fixou pode desafixar');

    expect($conversation->fresh()?->isPinned())->toBeTrue();
});

it('lets the Super Admin unpin what someone else pinned', function () {
    $conversation = Conversation::factory()->pinnedBy(User::factory()->create())->create();

    app(UnpinConversation::class)->handle($conversation, loginAsSuperAdmin());

    expect($conversation->isPinned())->toBeFalse();
});

it('lets anyone unpin when who pinned no longer exists', function () {
    $gone = User::factory()->create();
    $conversation = Conversation::factory()->pinnedBy($gone)->create();
    $gone->forceDelete();

    expect($conversation->fresh()?->pinned_by_user_id)->toBeNull()
        ->and($conversation->fresh()?->isPinned())->toBeTrue();

    app(UnpinConversation::class)->handle($conversation, loginAsAttendant());

    expect($conversation->isPinned())->toBeFalse();
});

it('refuses to unpin a conversation that is not pinned', function () {
    app(UnpinConversation::class)->handle(Conversation::factory()->create(), User::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'A conversa não está fixada');

it('drops the pin when the conversation closes, by the team or by any other path', function () {
    $actor = User::factory()->create();
    $byTeam = Conversation::factory()->pinnedBy($actor)->create();
    $byOtherPath = Conversation::factory()->pinnedBy($actor)->create();

    app(CloseConversation::class)->handle($byTeam, $actor, ClosingReason::factory()->create(), 'Resumo');
    $byOtherPath->forceFill(['closed_at' => now()])->save();

    expect($byTeam->fresh()?->pinned_at)->toBeNull()
        ->and($byTeam->fresh()?->pinned_by_user_id)->toBeNull()
        ->and($byOtherPath->fresh()?->pinned_at)->toBeNull()
        ->and($byOtherPath->fresh()?->pinned_by_user_id)->toBeNull();
});
