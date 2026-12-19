<?php

use App\Models\Stage;

it('assigns the next position when creating a stage without one', function () {
    Stage::factory()->create(['position' => 0]);
    Stage::factory()->create(['position' => 1]);

    $stage = Stage::factory()->create();

    expect($stage->position)->toBe(2);
});

it('keeps an explicit position when given', function () {
    $stage = Stage::factory()->create(['position' => 7]);

    expect($stage->position)->toBe(7);
});

it('orders stages by position and filters active ones', function () {
    $second = Stage::factory()->create(['position' => 1]);
    $first = Stage::factory()->create(['position' => 0]);
    Stage::factory()->inactive()->create(['position' => 2]);

    $ids = Stage::query()->active()->ordered()->pluck('id')->all();

    expect($ids)->toBe([$first->id, $second->id]);
});

it('finds the first active stage not handled by the ai', function () {
    Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    Stage::factory()->inactive()->create(['name' => 'ARQUIVO', 'position' => 1]);
    Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 2]);
    Stage::factory()->create(['name' => 'LOGISTICA', 'position' => 3]);

    expect(Stage::firstHumanStage()?->name)->toBe('ATENDIMENTO');
});

it('returns null when there is no active human stage', function () {
    Stage::factory()->handledByAi()->create();
    Stage::factory()->inactive()->create();

    expect(Stage::firstHumanStage())->toBeNull();
});

it('finds the first active stage handled by the ai', function () {
    Stage::factory()->handledByAi()->inactive()->create(['position' => 0]);
    $sdr = Stage::factory()->handledByAi()->create(['position' => 1]);
    Stage::factory()->handledByAi()->create(['position' => 2]);
    Stage::factory()->create(['position' => 3]);

    expect(Stage::aiStage()?->is($sdr))->toBeTrue();
});

it('returns null when no active stage is handled by the ai', function () {
    Stage::factory()->create();

    expect(Stage::aiStage())->toBeNull();
});

it('finds the active human stage marked to receive the ai handoff', function () {
    Stage::factory()->handledByAi()->create(['position' => 0]);
    Stage::factory()->create(['name' => 'FOLLOW UP', 'position' => 1]);
    Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 2, 'receives_ai_handoff' => true]);

    expect(Stage::aiHandoffStage()?->name)->toBe('ATENDIMENTO');
});

it('falls back to the first human stage when the marked one is missing, inactive or handled by the ai', function () {
    Stage::factory()->handledByAi()->create(['position' => 0, 'receives_ai_handoff' => true]);
    Stage::factory()->create(['name' => 'FOLLOW UP', 'position' => 1]);
    Stage::factory()->inactive()->create(['name' => 'ATENDIMENTO', 'position' => 2, 'receives_ai_handoff' => true]);

    expect(Stage::aiHandoffStage()?->name)->toBe('FOLLOW UP');
});
