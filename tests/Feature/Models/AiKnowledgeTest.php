<?php

use App\Enums\AiKnowledgeStatus;
use App\Models\AiKnowledge;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;

it('keeps only active, not expired knowledge in force for real conversations', function () {
    $active = AiKnowledge::factory()->create();
    AiKnowledge::factory()->testing()->create();
    AiKnowledge::factory()->inactive()->create();

    expect(AiKnowledge::inForce()->pluck('id')->all())->toBe([$active->id])
        ->and($active->isInForce())->toBeTrue();
});

it('adds the knowledge under test for the simulator, never the inactive one', function () {
    $active = AiKnowledge::factory()->create();
    $testing = AiKnowledge::factory()->testing()->create();
    $inactive = AiKnowledge::factory()->inactive()->create();

    expect(AiKnowledge::inForce(true)->orderBy('id')->pluck('id')->all())->toBe([$active->id, $testing->id])
        ->and($testing->isInForce())->toBeFalse()
        ->and($testing->isInForce(true))->toBeTrue()
        ->and($inactive->isInForce(true))->toBeFalse();
});

it('is in force through the whole local day it expires on', function () {
    // 22:30 of 6 December in São Paulo is already 7 December in UTC.
    Carbon::setTestNow('2026-12-07 01:30:00');

    $today = AiKnowledge::factory()->create(['expires_on' => '2026-12-06']);
    $yesterday = AiKnowledge::factory()->create(['expires_on' => '2026-12-05']);
    $never = AiKnowledge::factory()->create(['expires_on' => null]);

    expect(AiKnowledge::inForce()->orderBy('id')->pluck('id')->all())->toBe([$today->id, $never->id])
        ->and($today->isExpired())->toBeFalse()
        ->and($yesterday->isExpired())->toBeTrue()
        ->and($yesterday->isInForce(true))->toBeFalse()
        ->and($never->isExpired())->toBeFalse();
});

it('expires right after midnight in São Paulo', function () {
    Carbon::setTestNow('2026-12-07 03:00:01');

    $knowledge = AiKnowledge::factory()->create(['expires_on' => '2026-12-06']);

    expect($knowledge->isExpired())->toBeTrue()
        ->and(AiKnowledge::inForce()->count())->toBe(0);
});

it('starts under test and casts the status and the date', function () {
    $knowledge = AiKnowledge::query()->create(['title' => 'Festival', 'content' => 'No autódromo.']);

    expect($knowledge->refresh()->status)->toBe(AiKnowledgeStatus::Testing)
        ->and($knowledge->expires_on)->toBeNull()
        ->and(AiKnowledge::factory()->create(['expires_on' => '2026-12-06'])->refresh()->expires_on?->toDateString())->toBe('2026-12-06');
});

it('trims title, keywords and content and stores blank keywords as null', function () {
    $knowledge = AiKnowledge::factory()->create([
        'title' => '  Primavera Sound ',
        'keywords' => "  primavera, PS \n",
        'content' => "\n Festival em Interlagos.  ",
    ]);
    $blank = AiKnowledge::factory()->create(['keywords' => '   ']);

    expect($knowledge->title)->toBe('Primavera Sound')
        ->and($knowledge->keywords)->toBe('primavera, PS')
        ->and($knowledge->content)->toBe('Festival em Interlagos.')
        ->and($blank->keywords)->toBeNull();
});

it('refuses a title that differs only by case', function () {
    AiKnowledge::factory()->create(['title' => 'Primavera Sound']);

    expect(fn () => AiKnowledge::factory()->create(['title' => 'PRIMAVERA SOUND']))->toThrow(QueryException::class);
});

it('keeps the knowledge when who wrote it is deleted', function () {
    $user = User::factory()->create();
    $knowledge = AiKnowledge::factory()->create(['created_by_user_id' => $user->id, 'updated_by_user_id' => $user->id]);

    expect($knowledge->creator?->is($user))->toBeTrue()->and($knowledge->editor?->is($user))->toBeTrue();

    $user->delete();

    expect($knowledge->fresh()?->created_by_user_id)->toBeNull()
        ->and($knowledge->fresh()?->updated_by_user_id)->toBeNull();
});

it('labels the statuses in portuguese', function () {
    expect(AiKnowledgeStatus::Testing->label())->toBe('Em teste (só no Simulador)')
        ->and(AiKnowledgeStatus::Active->label())->toBe('Ativo')
        ->and(AiKnowledgeStatus::Inactive->label())->toBe('Inativo');
});
