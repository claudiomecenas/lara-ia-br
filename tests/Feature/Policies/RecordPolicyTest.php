<?php

use App\Enums\UserRole;
use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use App\Support\InitialContent;

beforeEach(fn () => app(InitialContent::class)->installPermissionsAndRoles());

function recordOf(string $model): object
{
    return match ($model) {
        Stage::class => Stage::factory()->create(),
        ClosingReason::class => ClosingReason::factory()->create(),
        Contact::class => Contact::factory()->create(),
        Conversation::class => Conversation::factory()->create(),
    };
}

function userHolding(?UserRole $role): User
{
    $user = User::factory()->create();

    if ($role !== null) {
        $user->assignRole($role->value);
    }

    return $user;
}

dataset('records', [Stage::class, ClosingReason::class, Contact::class, Conversation::class]);

it('lets anyone view, create and update records', function (string $model) {
    $record = recordOf($model);

    foreach ([null, UserRole::Attendant] as $role) {
        $user = userHolding($role);
        expect($user->can('viewAny', $model))->toBeTrue()
            ->and($user->can('view', $record))->toBeTrue()
            ->and($user->can('create', $model))->toBeTrue()
            ->and($user->can('update', $record))->toBeTrue();
    }
})->with('records');

it('denies deleting to attendants and users without a role', function (string $model) {
    $record = recordOf($model);

    foreach ([null, UserRole::Attendant] as $role) {
        $user = userHolding($role);
        expect($user->can('delete', $record))->toBeFalse()
            ->and($user->can('deleteAny', $model))->toBeFalse();
    }
})->with('records');

it('lets managers, administrators and the super admin delete', function (string $model) {
    $record = recordOf($model);

    foreach ([UserRole::Manager, UserRole::Administrator, UserRole::SuperAdmin] as $role) {
        $user = userHolding($role);
        expect($user->can('delete', $record))->toBeTrue()
            ->and($user->can('deleteAny', $model))->toBeTrue();
    }
})->with('records');
