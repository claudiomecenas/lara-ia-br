<?php

use App\Models\Stage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('a user is linked to stages and reads them back', function () {
    $stage = Stage::factory()->create();
    $user = User::factory()->create();
    $other = User::factory()->create();

    $user->stages()->attach($stage);

    expect($user->stageIds())->toBe([$stage->id])
        ->and($other->stageIds())->toBe([])
        ->and($stage->users->pluck('id')->all())->toBe([$user->id]);
});

it('deleting a user or a stage removes the link', function () {
    $stage = Stage::factory()->create();
    $otherStage = Stage::factory()->create();
    $user = User::factory()->create();
    $other = User::factory()->create();
    $user->stages()->attach([$stage->id, $otherStage->id]);
    $other->stages()->attach($stage);

    expect(DB::table('stage_user')->count())->toBe(3);

    $other->delete();
    expect(DB::table('stage_user')->count())->toBe(2);

    $stage->delete();
    expect(DB::table('stage_user')->count())->toBe(1);

    $user->delete();
    expect(DB::table('stage_user')->count())->toBe(0);
});
