<?php

use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

it('assigns the next position within its stage when created', function () {
    $stage = Stage::factory()->create();
    $otherStage = Stage::factory()->create();
    Conversation::factory()->for($stage)->create();
    Conversation::factory()->for($stage)->create();
    Conversation::factory()->for($otherStage)->create();

    $conversation = Conversation::factory()->for($stage)->create();

    expect($conversation->position)->toBe(2);
});

it('defaults opened_at to now', function () {
    Carbon::setTestNow('2026-10-13 15:00:00');

    $conversation = Conversation::factory()->create(['opened_at' => null]);

    expect($conversation->opened_at->toDateTimeString())->toBe('2026-10-13 15:00:00');
});

it('filters open conversations and orders by position', function () {
    $stage = Stage::factory()->create();
    $second = Conversation::factory()->for($stage)->create(['position' => 1]);
    $first = Conversation::factory()->for($stage)->create(['position' => 0]);
    Conversation::factory()->for($stage)->closed()->create(['position' => 2]);

    expect(Conversation::query()->open()->ordered()->pluck('id')->all())
        ->toBe([$first->id, $second->id]);
});

it('loads contact, stage and assignee', function () {
    $user = User::factory()->create();
    $conversation = Conversation::factory()->assignedTo($user)->create();

    $fresh = Conversation::query()->with(['contact', 'stage', 'assignee'])->findOrFail($conversation->id);

    expect($fresh->contact)->toBeInstanceOf(Contact::class)
        ->and($fresh->stage)->toBeInstanceOf(Stage::class)
        ->and($fresh->assignee?->id)->toBe($user->id);
});

it('formats last activity as time today and date otherwise', function () {
    Carbon::setTestNow('2026-10-13 15:00:00');

    $today = Conversation::factory()->make(['last_message_at' => '2026-10-13 09:05:00']);
    $past = Conversation::factory()->make(['last_message_at' => null, 'opened_at' => '2026-10-01 09:05:00']);

    // 09:05 UTC is 06:05 in São Paulo, the clock the card shows.
    expect($today->formattedLastActivity())->toBe('06:05')
        ->and($past->formattedLastActivity())->toBe('01/10/2026');
});

it('formats open duration in hours and minutes or days and hours', function () {
    Carbon::setTestNow('2026-10-13 15:00:00');

    $short = Conversation::factory()->make(['opened_at' => '2026-10-12 15:16:00']);
    $long = Conversation::factory()->make(['opened_at' => '2026-10-10 12:00:00']);

    expect($short->formattedOpenDuration())->toBe('23h 44m')
        ->and($long->formattedOpenDuration())->toBe('3d 3h');
});

it('scopes conversations assigned to a user', function () {
    $user = User::factory()->create();
    $mine = Conversation::factory()->assignedTo($user)->create();
    Conversation::factory()->create();

    expect(Conversation::query()->assignedTo($user)->pluck('id')->all())->toBe([$mine->id]);
});

it('scopes pending conversations as open, unassigned and outside the ai stage', function () {
    $human = Stage::factory()->create();
    $ai = Stage::factory()->handledByAi()->create();
    $pending = Conversation::factory()->for($human)->create();
    Conversation::factory()->for($human)->assignedTo(User::factory()->create())->create();
    Conversation::factory()->for($human)->closed()->create();
    Conversation::factory()->for($ai)->create();

    expect(Conversation::query()->pending()->pluck('id')->all())->toBe([$pending->id])
        ->and($pending->isPending())->toBeTrue();
});

it('scopes closed conversations', function () {
    $closed = Conversation::factory()->closed()->create();
    Conversation::factory()->create();

    expect(Conversation::query()->closed()->pluck('id')->all())->toBe([$closed->id]);
});

it('is writable only when open and outside the ai stage', function () {
    $open = Conversation::factory()->create();
    $closed = Conversation::factory()->closed()->create();
    $withAi = Conversation::factory()->for(Stage::factory()->handledByAi())->create();

    expect($open->isWritable())->toBeTrue()
        ->and($closed->isWritable())->toBeFalse()
        ->and($withAi->isWritable())->toBeFalse()
        ->and($withAi->isHandledByAi())->toBeTrue();
});

it('records activity from customer messages but not from notes', function () {
    $conversation = Conversation::factory()->create(['last_message_preview' => null, 'last_message_at' => null]);
    $note = Message::factory()->for($conversation)->note()->create(['body' => 'Nota']);

    $conversation->recordActivity($note);
    expect($conversation->last_message_preview)->toBeNull();

    $inbound = Message::factory()->for($conversation)->create(['body' => 'Olá, tudo bem?']);
    $conversation->recordActivity($inbound);

    expect($conversation->refresh()->last_message_preview)->toBe('Olá, tudo bem?')
        ->and($conversation->last_message_at?->equalTo($inbound->created_at))->toBeTrue();
});

it('lists messages of a conversation', function () {
    $conversation = Conversation::factory()->create();
    Message::factory()->count(2)->for($conversation)->create();

    expect($conversation->messages()->count())->toBe(2);
});

it('lists previous conversations of the same contact newest first, breaking ties by id', function () {
    $contact = Contact::factory()->create();
    $noon = CarbonImmutable::parse('2026-10-15 12:00:00');

    $oldest = Conversation::factory()->for($contact)->closed()->openedAt($noon->subDays(30))->create();
    $sameMinuteA = Conversation::factory()->for($contact)->closed()->openedAt($noon->subDay())->create();
    $sameMinuteB = Conversation::factory()->for($contact)->closed()->openedAt($noon->subDay())->create();
    $current = Conversation::factory()->for($contact)->openedAt($noon)->create();
    Conversation::factory()->closed()->openedAt($noon->subDays(2))->create(); // outro contato

    expect(Conversation::previousOf($current)->pluck('id')->all())
        ->toBe([$sameMinuteB->id, $sameMinuteA->id, $oldest->id]);
});

it('does not list the conversation itself nor later ones', function () {
    $contact = Contact::factory()->create();
    $noon = CarbonImmutable::parse('2026-10-15 12:00:00');

    $earlier = Conversation::factory()->for($contact)->closed()->openedAt($noon->subHour())->create();
    $current = Conversation::factory()->for($contact)->closed()->openedAt($noon)->create();
    Conversation::factory()->for($contact)->openedAt($noon->addHour())->create();

    expect(Conversation::previousOf($current)->pluck('id')->all())->toBe([$earlier->id]);
});

it('stores who closed it, why and the summary', function () {
    $reason = ClosingReason::factory()->create(['name' => 'Contratou']);
    $user = User::factory()->create();
    $conversation = Conversation::factory()->closed()->create([
        'closing_reason_id' => $reason->id,
        'closed_by_user_id' => $user->id,
        'summary' => 'Fechou o transfer.',
    ]);

    expect($conversation->closingReason->name)->toBe('Contratou')
        ->and($conversation->closedBy?->id)->toBe($user->id)
        ->and($conversation->summary)->toBe('Fechou o transfer.');
});
