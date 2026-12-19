<?php

use App\Models\QuickMessage;

it('lets an attendant view, create and edit but not delete', function () {
    $user = loginAsAttendant();
    $message = QuickMessage::factory()->create();

    expect($user->can('viewAny', QuickMessage::class))->toBeTrue()
        ->and($user->can('create', QuickMessage::class))->toBeTrue()
        ->and($user->can('update', $message))->toBeTrue()
        ->and($user->can('delete', $message))->toBeFalse();
});

it('lets someone with excluir_registros delete', function () {
    $user = loginAsAdministrator();

    expect($user->can('delete', QuickMessage::factory()->create()))->toBeTrue();
});
