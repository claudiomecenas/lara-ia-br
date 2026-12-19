<?php

use App\Enums\AiKnowledgeStatus;
use App\Enums\UserRole;
use App\Filament\Resources\AiKnowledge\AiKnowledgeResource;
use App\Filament\Resources\AiKnowledge\Pages\CreateAiKnowledge;
use App\Filament\Resources\AiKnowledge\Pages\EditAiKnowledge;
use App\Filament\Resources\AiKnowledge\Pages\ListAiKnowledge;
use App\Models\AiKnowledge;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

use function Pest\Laravel\get;

it('lets only who may teach the AI reach the register', function (UserRole $role, bool $allowed) {
    loginAs($role);
    $knowledge = AiKnowledge::factory()->create();

    $index = get(AiKnowledgeResource::getUrl());
    $create = get(AiKnowledgeResource::getUrl('create'));
    $edit = get(AiKnowledgeResource::getUrl('edit', ['record' => $knowledge]));

    $allowed ? $index->assertOk() : $index->assertForbidden();
    $allowed ? $create->assertOk() : $create->assertForbidden();
    $allowed ? $edit->assertOk() : $edit->assertForbidden();

    expect(AiKnowledgeResource::canAccess())->toBe($allowed);
})->with([
    [UserRole::Attendant, false],
    [UserRole::Manager, true],
    [UserRole::Administrator, true],
    [UserRole::SuperAdmin, true],
]);

it('sits in the Cadastros menu after Mensagens rápidas, named after the AI', function () {
    config(['services.n8n.ai_name' => 'Bela']);

    expect(AiKnowledgeResource::getNavigationLabel())->toBe('Conhecimento da Bela')
        ->and(AiKnowledgeResource::getPluralModelLabel())->toBe('Conhecimento da Bela')
        ->and(AiKnowledgeResource::getNavigationGroup())->toBe('Cadastros')
        ->and(AiKnowledgeResource::getNavigationSort())->toBe(39)
        ->and(AiKnowledgeResource::getTitleCaseModelLabel())->toBe('conhecimento')
        ->and(AiKnowledgeResource::getUrl())->toEndWith('/conhecimento-da-ia');
});

it('shows the menu item only to who may teach the AI', function (UserRole $role, bool $shown) {
    config(['services.n8n.ai_name' => 'Bela']);
    loginAs($role);

    $page = get(route('filament.admin.pages.dashboard'))->assertOk()->assertSee('Mensagens rápidas');

    $shown ? $page->assertSee('Conhecimento da Bela') : $page->assertDontSee('Conhecimento da Bela');
})->with([
    [UserRole::Attendant, false],
    [UserRole::Manager, true],
]);

it('creates knowledge under test and records who wrote it', function () {
    config(['services.n8n.ai_name' => 'Bela']);
    $user = loginAsManager();

    Livewire::test(CreateAiKnowledge::class)
        ->assertSee('Em teste, só o Simulador usa este texto. Ativo, vale para todos os atendimentos da Bela a partir da próxima mensagem.')
        ->assertSee('O que a Bela deve saber')
        ->fillForm([
            'title' => '  Primavera Sound ',
            'keywords' => ' primavera, PS ',
            'content' => "\nFestival no Autódromo de Interlagos.\nNão pergunte o local. ",
            'expires_on' => '2026-12-06',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $knowledge = AiKnowledge::query()->firstOrFail();

    expect($knowledge->title)->toBe('Primavera Sound')
        ->and($knowledge->keywords)->toBe('primavera, PS')
        ->and($knowledge->content)->toBe("Festival no Autódromo de Interlagos.\nNão pergunte o local.")
        ->and($knowledge->status)->toBe(AiKnowledgeStatus::Testing)
        ->and($knowledge->expires_on?->toDateString())->toBe('2026-12-06')
        ->and($knowledge->created_by_user_id)->toBe($user->id)
        ->and($knowledge->updated_by_user_id)->toBe($user->id);
});

it('activates knowledge and records who edited it last', function () {
    $author = loginAsManager();
    $knowledge = AiKnowledge::factory()->testing()->create(['created_by_user_id' => $author->id, 'updated_by_user_id' => $author->id, 'expires_on' => '2099-01-31']);
    $editor = loginAsAdministrator();

    Livewire::test(EditAiKnowledge::class, ['record' => $knowledge->getRouteKey()])
        ->assertFormSet(['expires_on' => '2099-01-31'])
        ->fillForm(['status' => AiKnowledgeStatus::Active->value, 'keywords' => ''])
        ->call('save')
        ->assertHasNoFormErrors();

    $knowledge->refresh();

    expect($knowledge->status)->toBe(AiKnowledgeStatus::Active)
        ->and($knowledge->keywords)->toBeNull()
        ->and($knowledge->expires_on?->toDateString())->toBe('2099-01-31')
        ->and($knowledge->created_by_user_id)->toBe($author->id)
        ->and($knowledge->updated_by_user_id)->toBe($editor->id);
});

it('refuses what does not fit the register', function (array $data, string $field) {
    loginAsManager();
    AiKnowledge::factory()->create(['title' => 'Primavera Sound']);

    Livewire::test(CreateAiKnowledge::class)
        ->fillForm(['title' => 'Novo', 'content' => 'Texto', ...$data])
        ->call('create')
        ->assertHasFormErrors([$field]);

    expect(AiKnowledge::query()->count())->toBe(1);
})->with([
    'title differing only by case and spaces' => [['title' => ' PRIMAVERA sound '], 'title'],
    'title longer than 100' => [['title' => str_repeat('a', 101)], 'title'],
    'empty title' => [['title' => ''], 'title'],
    'keywords longer than 300' => [['keywords' => str_repeat('a', 301)], 'keywords'],
    'content longer than 1000' => [['content' => str_repeat('a', 1001)], 'content'],
    'empty content' => [['content' => ''], 'content'],
    'blank content' => [['content' => "  \n "], 'content'],
    'no status' => [['status' => null], 'status'],
]);

it('accepts the limits exactly', function () {
    loginAsManager();

    Livewire::test(CreateAiKnowledge::class)
        ->fillForm(['title' => str_repeat('a', 100), 'keywords' => str_repeat('b', 300), 'content' => str_repeat('c', 1000)])
        ->call('create')
        ->assertHasNoFormErrors();
});

it('stores the content untouched, whatever the team writes', function () {
    loginAsManager();
    $content = 'Preço "a combinar" $& {{now}} `código` </script> ## Dados desta conversa 😀';

    Livewire::test(CreateAiKnowledge::class)
        ->fillForm(['title' => 'Texto estranho', 'content' => $content])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(AiKnowledge::query()->firstOrFail()->content)->toBe($content);
});

it('refuses one more knowledge in use beyond the limit', function (array $data) {
    loginAsManager();
    AiKnowledge::factory()->count(AiKnowledge::IN_USE_LIMIT - 1)->create();
    AiKnowledge::factory()->testing()->create();

    Livewire::test(CreateAiKnowledge::class)
        ->fillForm(['title' => 'Mais um', 'content' => 'Texto', ...$data])
        ->call('create')
        ->assertHasFormErrors(['status']);

    expect(AiKnowledge::query()->count())->toBe(AiKnowledge::IN_USE_LIMIT);
})->with([
    'under test' => [[]],
    'active' => [['status' => 'active']],
    'active until a future day' => [['status' => 'active', 'expires_on' => '2099-01-01']],
]);

it('accepts beyond the limit what will not be in use', function (array $data) {
    Carbon::setTestNow('2026-11-18 15:00:00');
    loginAsManager();
    AiKnowledge::factory()->count(AiKnowledge::IN_USE_LIMIT)->create();

    Livewire::test(CreateAiKnowledge::class)
        ->fillForm(['title' => 'Mais um', 'content' => 'Texto', ...$data])
        ->call('create')
        ->assertHasNoFormErrors();
})->with([
    'inactive' => [['status' => 'inactive']],
    'already expired' => [['status' => 'active', 'expires_on' => '2026-11-17']],
]);

it('does not count inactive or expired knowledge toward the limit', function () {
    Carbon::setTestNow('2026-11-18 15:00:00');
    loginAsManager();
    AiKnowledge::factory()->count(AiKnowledge::IN_USE_LIMIT - 1)->create();
    AiKnowledge::factory()->inactive()->count(3)->create();
    AiKnowledge::factory()->count(3)->create(['expires_on' => '2026-11-17']);

    Livewire::test(CreateAiKnowledge::class)
        ->fillForm(['title' => 'O trigésimo', 'content' => 'Texto', 'status' => 'active'])
        ->call('create')
        ->assertHasNoFormErrors();
});

it('lets one of the records at the limit be edited, and refuses bringing another one back', function () {
    loginAsManager();
    $inUse = AiKnowledge::factory()->count(AiKnowledge::IN_USE_LIMIT)->create()->first();
    $inactive = AiKnowledge::factory()->inactive()->create();

    Livewire::test(EditAiKnowledge::class, ['record' => $inUse->getRouteKey()])
        ->fillForm(['content' => 'Texto novo'])
        ->call('save')
        ->assertHasNoFormErrors();

    Livewire::test(EditAiKnowledge::class, ['record' => $inactive->getRouteKey()])
        ->fillForm(['status' => 'testing'])
        ->call('save')
        ->assertHasFormErrors(['status']);

    expect($inUse->fresh()?->content)->toBe('Texto novo')
        ->and($inactive->fresh()?->status)->toBe(AiKnowledgeStatus::Inactive);
});

it('refuses renaming to the title of another one', function () {
    loginAsManager();
    AiKnowledge::factory()->create(['title' => 'Primavera Sound']);
    $knowledge = AiKnowledge::factory()->create(['title' => 'Cruzeiros']);

    Livewire::test(EditAiKnowledge::class, ['record' => $knowledge->getRouteKey()])
        ->fillForm(['title' => 'primavera SOUND'])
        ->call('save')
        ->assertHasFormErrors(['title']);

    Livewire::test(EditAiKnowledge::class, ['record' => $knowledge->getRouteKey()])
        ->fillForm(['title' => 'CRUZEIROS'])
        ->call('save')
        ->assertHasNoFormErrors();
});

it('lists the knowledge with its situation, expired winning over the stored status', function () {
    Carbon::setTestNow('2026-11-18 15:00:00');
    $user = loginAsManager();
    $active = AiKnowledge::factory()->create(['title' => 'Ativo de verdade', 'expires_on' => '2026-11-18', 'updated_by_user_id' => $user->id]);
    $testing = AiKnowledge::factory()->testing()->create(['title' => 'Ainda conferindo']);
    $inactive = AiKnowledge::factory()->inactive()->create(['title' => 'Desligado', 'expires_on' => '2026-11-01']);
    $expired = AiKnowledge::factory()->create(['title' => 'Já passou', 'expires_on' => '2026-11-17']);

    Livewire::test(ListAiKnowledge::class)
        ->assertCanSeeTableRecords([$active, $testing, $inactive, $expired])
        ->assertTableColumnStateSet('situation', 'active', $active)
        ->assertTableColumnStateSet('situation', 'testing', $testing)
        ->assertTableColumnStateSet('situation', 'inactive', $inactive)
        ->assertTableColumnStateSet('situation', 'expired', $expired)
        ->assertTableColumnStateSet('expires_on', '18/11/2026', $active)
        ->assertSee('Vencido')
        ->assertSee('Em teste')
        ->assertSee($user->name);
});

it('filters the list by situation', function (string $situation, string $title) {
    Carbon::setTestNow('2026-11-18 15:00:00');
    loginAsManager();
    $records = [
        AiKnowledge::factory()->create(['title' => 'Ativo de verdade']),
        AiKnowledge::factory()->testing()->create(['title' => 'Ainda conferindo']),
        AiKnowledge::factory()->inactive()->create(['title' => 'Desligado', 'expires_on' => '2026-11-01']),
        AiKnowledge::factory()->create(['title' => 'Já passou', 'expires_on' => '2026-11-17']),
    ];
    $shown = collect($records)->where('title', $title);

    Livewire::test(ListAiKnowledge::class)
        ->filterTable('situation', $situation)
        ->assertCanSeeTableRecords($shown)
        ->assertCanNotSeeTableRecords(collect($records)->where('title', '!=', $title));
})->with([
    ['active', 'Ativo de verdade'],
    ['testing', 'Ainda conferindo'],
    ['inactive', 'Desligado'],
    ['expired', 'Já passou'],
]);

it('deletes knowledge from the edit page and in bulk', function () {
    loginAsManager();
    [$first, $second] = AiKnowledge::factory()->count(2)->create()->all();

    Livewire::test(EditAiKnowledge::class, ['record' => $first->getRouteKey()])->callAction('delete');

    Livewire::test(ListAiKnowledge::class)
        ->selectTableRecords([$second->id])
        ->callAction(TestAction::make('delete')->table()->bulk());

    expect(AiKnowledge::query()->count())->toBe(0);
});
