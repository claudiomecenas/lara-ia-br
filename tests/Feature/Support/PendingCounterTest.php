<?php

use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use App\Support\PendingCounter;

it('counts the open conversations waiting for an attendant', function () {
    $user = User::factory()->create();
    Conversation::factory()->count(2)->create();
    Conversation::factory()->assignedTo(User::factory()->create())->create();
    Conversation::factory()->closed()->create();
    Conversation::factory()->for(Stage::factory()->handledByAi())->create();

    expect(PendingCounter::count($user))->toBe(2);
});

it('ignores the conversations of the simulator', function () {
    $user = User::factory()->create();
    Conversation::factory()->create();
    Conversation::factory()->simulation()->create();

    expect(PendingCounter::count($user))->toBe(1);
});

it('follows the stages of the user', function () {
    $a = Stage::factory()->create();
    $b = Stage::factory()->create();
    $c = Stage::factory()->create();
    User::factory()->create()->stages()->attach($b);
    foreach ([$a, $b, $c] as $stage) {
        Conversation::factory()->for($stage)->create();
    }
    $free = User::factory()->create();
    $ofA = User::factory()->create();
    $ofA->stages()->attach($a);

    expect(PendingCounter::count($free))->toBe(3)
        ->and(PendingCounter::count($ofA->fresh()))->toBe(2);
});
