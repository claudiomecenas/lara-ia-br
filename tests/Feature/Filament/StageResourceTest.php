<?php

use App\Filament\Resources\Stages\Pages\CreateStage;
use App\Filament\Resources\Stages\Pages\EditStage;
use App\Filament\Resources\Stages\Pages\ListStages;
use App\Models\Conversation;
use App\Models\Stage;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Illuminate\Database\QueryException;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;

beforeEach(fn () => loginAsAttendant());

it('lists stages', function () {
    $stages = Stage::factory()->count(2)->create();

    Livewire::test(ListStages::class)
        ->assertOk()
        ->assertCanSeeTableRecords($stages);
});

it('creates a stage at the last position', function () {
    Stage::factory()->create(['position' => 0]);

    Livewire::test(CreateStage::class)
        ->fillForm(['name' => 'FOLLOW UP', 'color' => '#123456', 'is_active' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas(Stage::class, ['name' => 'FOLLOW UP', 'color' => '#123456', 'position' => 1]);
});

it('validates required fields', function () {
    Livewire::test(CreateStage::class)
        ->fillForm(['name' => '', 'color' => ''])
        ->call('create')
        ->assertHasFormErrors(['name' => 'required', 'color' => 'required']);
});

it('edits a stage', function () {
    $stage = Stage::factory()->create();

    Livewire::test(EditStage::class, ['record' => $stage->getRouteKey()])
        ->fillForm(['name' => 'NOVO NOME', 'is_active' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($stage->refresh())->name->toBe('NOVO NOME')->is_active->toBeFalse();
});

it('blocks deleting a stage that still has open conversations', function () {
    loginAsManager();

    $stage = Stage::factory()->create();
    Conversation::factory()->for($stage)->create();
    Conversation::factory()->for($stage)->closed()->create();

    Livewire::test(EditStage::class, ['record' => $stage->getRouteKey()])
        ->callAction('delete')
        ->assertNotified(Notification::make()->danger()->title('Etapa possui conversas abertas')->body('Mova ou feche as conversas abertas desta etapa antes de excluí-la.'));

    expect(Stage::query()->whereKey($stage->id)->exists())->toBeTrue();
});

it('deletes a stage whose conversations are all closed, and they stay without a stage', function () {
    loginAsManager();

    $stage = Stage::factory()->create();
    $closed = Conversation::factory()->for($stage)->closed()->create();
    $legacy = Conversation::factory()->legacy()->for($stage)->create();
    $elsewhere = Conversation::factory()->closed()->create();

    Livewire::test(EditStage::class, ['record' => $stage->getRouteKey()])
        ->callAction('delete');

    expect(Stage::query()->whereKey($stage->id)->exists())->toBeFalse()
        ->and($closed->fresh()->stage_id)->toBeNull()
        ->and($closed->fresh()->isOpen())->toBeFalse()
        ->and(Conversation::withLegacy()->findOrFail($legacy->id)->stage_id)->toBeNull()
        ->and($elsewhere->fresh()->stage_id)->not->toBeNull();
});

it('bulk deletes stages whose conversations are all closed', function () {
    loginAsManager();

    $stage = Stage::factory()->create();
    $closed = Conversation::factory()->for($stage)->closed()->create();
    $empty = Stage::factory()->create();

    Livewire::test(ListStages::class)
        ->selectTableRecords([$stage->id, $empty->id])
        ->callAction(TestAction::make('delete')->table()->bulk());

    expect(Stage::query()->whereKey([$stage->id, $empty->id])->exists())->toBeFalse()
        ->and($closed->fresh()->stage_id)->toBeNull();
});

it('blocks deleting a stage with an open conversation of the simulator, hidden from the operation', function () {
    loginAsManager();

    $stage = Stage::factory()->create();
    Conversation::factory()->simulation()->for($stage)->create();

    Livewire::test(EditStage::class, ['record' => $stage->getRouteKey()])
        ->callAction('delete')
        ->assertNotified('Etapa possui conversas abertas');

    expect(Stage::query()->whereKey($stage->id)->exists())->toBeTrue();
});

it('tells before deleting how many closed conversations will stay without a stage', function () {
    loginAsManager();

    $stage = Stage::factory()->create(['name' => 'ANTIGA']);
    Conversation::factory()->for($stage)->closed()->count(2)->create();
    Conversation::factory()->legacy()->for($stage)->create();

    Livewire::test(EditStage::class, ['record' => $stage->getRouteKey()])
        ->mountAction('delete')
        ->assertMountedActionModalSee('3 conversas fechadas desta etapa continuam no histórico, sem etapa.');
});

it('never leaves an open conversation without a stage, even when the stage is deleted outside the panel', function () {
    $stage = Stage::factory()->create();
    Conversation::factory()->for($stage)->create();

    expect(fn () => $stage->delete())->toThrow(QueryException::class);
});

it('deletes an empty stage', function () {
    loginAsManager();

    $stage = Stage::factory()->create();

    Livewire::test(EditStage::class, ['record' => $stage->getRouteKey()])
        ->callAction('delete');

    expect(Stage::query()->whereKey($stage->id)->exists())->toBeFalse();
});

it('counts only open conversations in the table', function () {
    $stage = Stage::factory()->create();
    Conversation::factory()->for($stage)->create();
    Conversation::factory()->for($stage)->closed()->create();

    Livewire::test(ListStages::class)
        ->assertTableColumnStateSet('conversations_count', 1, $stage);
});

it('blocks bulk deleting stages that still have conversations', function () {
    loginAsManager();

    $withConversations = Stage::factory()->create();
    Conversation::factory()->for($withConversations)->create();
    $empty = Stage::factory()->create();

    Livewire::test(ListStages::class)
        ->selectTableRecords([$withConversations->id, $empty->id])
        ->callAction(TestAction::make('delete')->table()->bulk())
        ->assertNotified('Etapa possui conversas abertas');

    expect(Stage::query()->whereKey($withConversations->id)->exists())->toBeTrue()
        ->and(Stage::query()->whereKey($empty->id)->exists())->toBeTrue();
});

it('toggles handled by ai on a stage', function () {
    $stage = Stage::factory()->create();

    Livewire::test(EditStage::class, ['record' => $stage->getRouteKey()])
        ->fillForm(['handled_by_ai' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($stage->refresh()->handled_by_ai)->toBeTrue();
});

it('hides delete from attendants', function () {
    $stage = Stage::factory()->create();

    Livewire::test(EditStage::class, ['record' => $stage->getRouteKey()])
        ->assertActionHidden('delete');
});

it('hides bulk delete from attendants', function () {
    Stage::factory()->create();

    Livewire::test(ListStages::class)
        ->assertActionHidden(TestAction::make('delete')->table()->bulk());
});
