<?php

use App\Filament\Resources\ClosingReasons\Pages\CreateClosingReason;
use App\Filament\Resources\ClosingReasons\Pages\EditClosingReason;
use App\Filament\Resources\ClosingReasons\Pages\ListClosingReasons;
use App\Models\ClosingReason;
use App\Models\Conversation;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;

beforeEach(fn () => loginAsAttendant());

it('lists reasons', function () {
    $reasons = ClosingReason::factory()->count(2)->create();

    Livewire::test(ListClosingReasons::class)->assertOk()->assertCanSeeTableRecords($reasons);
});

it('creates a reason at the last position', function () {
    ClosingReason::factory()->create(['position' => 0]);

    Livewire::test(CreateClosingReason::class)
        ->fillForm(['name' => 'Remarcou', 'is_active' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas(ClosingReason::class, ['name' => 'Remarcou', 'position' => 1]);
});

it('requires a unique name', function () {
    ClosingReason::factory()->create(['name' => 'Contratou']);

    Livewire::test(CreateClosingReason::class)
        ->fillForm(['name' => 'Contratou'])
        ->call('create')
        ->assertHasFormErrors(['name' => 'unique']);
});

it('edits a reason', function () {
    $reason = ClosingReason::factory()->create();

    Livewire::test(EditClosingReason::class, ['record' => $reason->getRouteKey()])
        ->fillForm(['name' => 'Novo nome', 'is_active' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($reason->refresh())->name->toBe('Novo nome')->is_active->toBeFalse();
});

it('blocks deleting a reason used by conversations', function () {
    loginAsManager();

    $used = ClosingReason::factory()->create();
    Conversation::factory()->closed()->create(['closing_reason_id' => $used->id]);

    Livewire::test(EditClosingReason::class, ['record' => $used->getRouteKey()])
        ->callAction('delete')
        ->assertNotified('Motivo em uso');

    expect(ClosingReason::query()->whereKey($used->id)->exists())->toBeTrue();
});

it('deletes an unused reason', function () {
    loginAsManager();

    $unused = ClosingReason::factory()->create();

    Livewire::test(EditClosingReason::class, ['record' => $unused->getRouteKey()])
        ->callAction('delete');

    expect(ClosingReason::query()->whereKey($unused->id)->exists())->toBeFalse();
});

it('hides delete from attendants', function () {
    $reason = ClosingReason::factory()->create();

    Livewire::test(EditClosingReason::class, ['record' => $reason->getRouteKey()])
        ->assertActionHidden('delete');
});

it('hides bulk delete from attendants', function () {
    ClosingReason::factory()->create();

    Livewire::test(ListClosingReasons::class)
        ->assertActionHidden(TestAction::make('delete')->table()->bulk());
});
