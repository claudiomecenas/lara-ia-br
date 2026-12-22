<?php

use App\Actions\Ai\AiSettingsActionNotAllowed;
use App\Actions\Ai\CreateSuggestedKnowledge;
use App\Enums\AiKnowledgeStatus;
use App\Models\AiKnowledge;
use App\Support\Ai\Segment;
use App\Support\Ai\SegmentCatalog;
use App\Support\Ai\SuggestedKnowledgeResult;

function deliveryToSuggestFrom(): Segment
{
    return SegmentCatalog::find('delivery-de-comida') ?? throw new LogicException('The catalog lost the delivery.');
}

it('creates the suggested items under test, touching nothing that exists', function () {
    $existing = AiKnowledge::factory()->create(['title' => 'Festival Inventado'])->refresh();
    $suggested = deliveryToSuggestFrom()->suggestedKnowledge;

    $result = app(CreateSuggestedKnowledge::class)->handle('delivery-de-comida');

    $created = AiKnowledge::query()->whereKeyNot($existing->id)->orderBy('id')->get();

    expect($result)->toEqual(new SuggestedKnowledgeResult(created: count($suggested), repeated: 0, leftOut: 0))
        ->and($suggested)->not->toBeEmpty()
        ->and($created->map->only(['title', 'content'])->all())->toBe($suggested)
        ->and($created->every(fn (AiKnowledge $item): bool => $item->status === AiKnowledgeStatus::Testing && $item->expires_on === null))->toBeTrue()
        ->and($existing->fresh()?->getAttributes())->toBe($existing->getAttributes());
});

it('skips a title that exists, whatever its case and situation', function () {
    $suggested = deliveryToSuggestFrom()->suggestedKnowledge;
    $existing = AiKnowledge::factory()->inactive()->create([
        'title' => mb_strtoupper($suggested[0]['title']),
        'content' => 'Texto da equipe.',
    ]);

    $result = app(CreateSuggestedKnowledge::class)->handle('delivery-de-comida');

    expect($result)->toEqual(new SuggestedKnowledgeResult(created: count($suggested) - 1, repeated: 1, leftOut: 0))
        ->and(AiKnowledge::query()->count())->toBe(count($suggested))
        ->and($existing->fresh()?->content)->toBe('Texto da equipe.');
});

it('creates nothing the second time', function () {
    $total = count(deliveryToSuggestFrom()->suggestedKnowledge);
    app(CreateSuggestedKnowledge::class)->handle('delivery-de-comida');

    expect(app(CreateSuggestedKnowledge::class)->handle('delivery-de-comida'))
        ->toEqual(new SuggestedKnowledgeResult(created: 0, repeated: $total, leftOut: 0))
        ->and(AiKnowledge::query()->count())->toBe($total);
});

it('stops at the limit of items in use and says how many were left out', function () {
    $total = count(deliveryToSuggestFrom()->suggestedKnowledge);
    AiKnowledge::factory()->count(AiKnowledge::IN_USE_LIMIT - 3)->create();
    AiKnowledge::factory()->testing()->create();
    // Neither of these is in use, so they take no room.
    AiKnowledge::factory()->inactive()->create();
    AiKnowledge::factory()->create(['expires_on' => '2020-01-01']);

    $result = app(CreateSuggestedKnowledge::class)->handle('delivery-de-comida');

    expect($result)->toEqual(new SuggestedKnowledgeResult(created: 2, repeated: 0, leftOut: $total - 2))
        ->and(AiKnowledge::inForce(true)->count())->toBe(AiKnowledge::IN_USE_LIMIT);
});

it('creates nothing when the limit was already passed', function () {
    $total = count(deliveryToSuggestFrom()->suggestedKnowledge);
    AiKnowledge::factory()->count(AiKnowledge::IN_USE_LIMIT + 1)->create();

    expect(app(CreateSuggestedKnowledge::class)->handle('delivery-de-comida'))
        ->toEqual(new SuggestedKnowledgeResult(created: 0, repeated: 0, leftOut: $total));
});

it('refuses a segment out of the catalog', function () {
    expect(fn () => app(CreateSuggestedKnowledge::class)->handle('nao-existe'))
        ->toThrow(fn (AiSettingsActionNotAllowed $e) => expect($e->field)->toBe('segment'));

    expect(AiKnowledge::query()->count())->toBe(0);
});
