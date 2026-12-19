<?php

use App\Actions\Atendimento\ReorderStages;
use App\Models\Stage;

it('moves an active stage to the given position among active stages', function () {
    [$a, $b, $c] = [
        Stage::factory()->create(['position' => 0]),
        Stage::factory()->create(['position' => 1]),
        Stage::factory()->create(['position' => 2]),
    ];

    app(ReorderStages::class)->handle($c, 0);

    expect(Stage::query()->ordered()->pluck('id')->all())->toBe([$c->id, $a->id, $b->id])
        ->and(Stage::query()->ordered()->pluck('position')->all())->toBe([0, 1, 2]);
});

it('keeps inactive stages after the active ones', function () {
    $a = Stage::factory()->create(['position' => 0]);
    $inactive = Stage::factory()->inactive()->create(['position' => 1]);
    $b = Stage::factory()->create(['position' => 2]);

    app(ReorderStages::class)->handle($b, 0);

    expect(Stage::query()->ordered()->pluck('id')->all())->toBe([$b->id, $a->id, $inactive->id])
        ->and(Stage::query()->ordered()->pluck('position')->all())->toBe([0, 1, 2]);
});

it('clamps positions beyond the end', function () {
    $a = Stage::factory()->create(['position' => 0]);
    $b = Stage::factory()->create(['position' => 1]);

    app(ReorderStages::class)->handle($a, 50);

    expect(Stage::query()->ordered()->pluck('id')->all())->toBe([$b->id, $a->id]);
});

it('does nothing for an inactive stage', function () {
    $a = Stage::factory()->create(['position' => 0]);
    $inactive = Stage::factory()->inactive()->create(['position' => 1]);

    app(ReorderStages::class)->handle($inactive, 0);

    expect(Stage::query()->ordered()->pluck('id')->all())->toBe([$a->id, $inactive->id]);
});
