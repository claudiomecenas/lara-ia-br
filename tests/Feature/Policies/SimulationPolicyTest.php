<?php

use App\Models\Simulation;
use App\Models\User;
use App\Policies\SimulationPolicy;

it('lets any user view and start simulations', function () {
    $user = loginAsAttendant();
    $simulation = Simulation::factory()->create();

    expect($user->can('viewAny', Simulation::class))->toBeTrue()
        ->and($user->can('view', $simulation))->toBeTrue()
        ->and($user->can('create', Simulation::class))->toBeTrue();
});

it('allows only the tester to evaluate', function () {
    $tester = loginAsAttendant();
    $other = User::factory()->create();
    $simulation = Simulation::factory()->for($tester)->create();

    expect($tester->can('update', $simulation))->toBeTrue()
        ->and($other->can('update', $simulation))->toBeFalse();
});

it('has no delete abilities', function () {
    expect(method_exists(SimulationPolicy::class, 'delete'))->toBeFalse()
        ->and(method_exists(SimulationPolicy::class, 'deleteAny'))->toBeFalse();
});
