<?php

use App\Filament\Pages\Atendimento;
use App\Filament\Pages\Chat;
use App\Filament\Resources\Stages\StageResource;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Livewire\Livewire;

it('redirects guests to the login page', function () {
    $this->get('/admin/atendimento')->assertRedirect('/admin/login');
});

it('renders for an authenticated attendant', function () {
    loginAsAttendant();

    $this->get('/admin/atendimento')->assertOk()->assertSee('Atendimento');

    Livewire::test(Atendimento::class)->assertOk();
});

it('renders active stages in order and hides inactive ones', function () {
    loginAsAttendant();
    Stage::factory()->create(['name' => 'LOGISTICA', 'position' => 2]);
    Stage::factory()->create(['name' => 'SDR', 'position' => 0]);
    Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    Stage::factory()->inactive()->create(['name' => 'ARQUIVO', 'position' => 3]);

    Livewire::test(Atendimento::class)
        ->assertSeeInOrder(['SDR', 'ATENDIMENTO', 'LOGISTICA'])
        ->assertDontSee('ARQUIVO');
});

it('renders open conversation cards inside their stage and hides closed ones', function () {
    loginAsAttendant();
    $user = User::factory()->create(['name' => 'Felipe Tavares']);
    $stage = Stage::factory()->create(['name' => 'SDR']);
    Conversation::factory()->for($stage)->assignedTo($user)->create([
        'last_message_preview' => 'Preciso de algumas informações',
        'unread_count' => 3,
    ])->contact->update(['name' => 'Rafaela Ferreira']);
    Conversation::factory()->for($stage)->closed()->create()->contact->update(['name' => 'Fechada Silva']);
    Conversation::factory()->for($stage)->create(['last_message_preview' => null]);

    Livewire::test(Atendimento::class)
        ->assertSee('Rafaela Ferreira')
        ->assertSee('Preciso de algumas informações')
        ->assertSee('Felipe Tavares')
        ->assertSee('Sem atendente')
        ->assertSee('Sem mensagens')
        ->assertDontSee('Fechada Silva');
});

it('shows a placeholder for empty stages', function () {
    loginAsAttendant();
    Stage::factory()->create();

    Livewire::test(Atendimento::class)->assertSee('Nenhuma conversa');
});

it('moves a conversation between stages via drag and drop', function () {
    loginAsAttendant();
    $source = Stage::factory()->create(['position' => 0]);
    $target = Stage::factory()->create(['position' => 1]);
    $moved = Conversation::factory()->for($source)->create();
    $existing = Conversation::factory()->for($target)->create();

    Livewire::test(Atendimento::class)
        ->call('moveConversation', (string) $moved->id, 0, (string) $target->id)
        ->assertOk();

    expect($moved->refresh())->stage_id->toBe($target->id)->position->toBe(0)
        ->and($existing->refresh()->position)->toBe(1);
});

it('reorders stages via drag and drop', function () {
    loginAsAttendant();
    $a = Stage::factory()->create(['position' => 0]);
    $b = Stage::factory()->create(['position' => 1]);

    Livewire::test(Atendimento::class)
        ->call('reorderStages', (string) $b->id, 0)
        ->assertOk();

    expect(Stage::query()->ordered()->pluck('id')->all())->toBe([$b->id, $a->id]);
});

it('returns 404 when moving to an inactive or unknown stage', function () {
    loginAsAttendant();
    $conversation = Conversation::factory()->create();
    $inactive = Stage::factory()->inactive()->create();

    Livewire::test(Atendimento::class)
        ->call('moveConversation', $conversation->id, 0, $inactive->id)
        ->assertNotFound();

    Livewire::test(Atendimento::class)
        ->call('moveConversation', $conversation->id, 0, 999999)
        ->assertNotFound();
});

it('renders the sortable attributes', function () {
    loginAsAttendant();
    $stage = Stage::factory()->create();
    Conversation::factory()->for($stage)->create();

    Livewire::test(Atendimento::class)
        ->assertSeeHtml('wire:sort="reorderStages"')
        ->assertSeeHtml('wire:sort="moveConversation"')
        ->assertSeeHtml('wire:sort:group="conversations"')
        ->assertSeeHtml('wire:sort:group-id="'.$stage->id.'"');
});

it('creates a stage at the last position from the header action', function () {
    loginAsAttendant();
    Stage::factory()->create(['position' => 0]);

    Livewire::test(Atendimento::class)
        ->callAction('createStage', data: ['name' => 'FOLLOW UP', 'color' => '#ABCDEF'])
        ->assertHasNoFormErrors()
        ->assertNotified('Etapa criada')
        ->assertSee('FOLLOW UP');

    expect(Stage::query()->where('name', 'FOLLOW UP')->firstOrFail())
        ->position->toBe(1)
        ->is_active->toBeTrue();
});

it('validates the new stage form', function () {
    loginAsAttendant();

    Livewire::test(Atendimento::class)
        ->callAction('createStage', data: ['name' => '', 'color' => 'blue'])
        ->assertHasFormErrors(['name' => 'required', 'color' => 'regex']);
});

it('links to the stage resource', function () {
    loginAsAttendant();

    Livewire::test(Atendimento::class)
        ->assertActionExists('manageStages')
        ->assertActionHasUrl('manageStages', StageResource::getUrl());
});

it('holds refreshes while a drag is in progress and runs one at the end', function () {
    loginAsAttendant();
    Stage::factory()->create();

    Livewire::test(Atendimento::class)
        ->assertSeeHtml('x-on:start="dragging = true"')
        ->assertSeeHtml('x-on:end="dragging = false; if (pending) { pending = false; $wire.refreshBoard() }"');
});

it('links each card to the conversation in the chat', function () {
    loginAsAttendant();
    $conversation = Conversation::factory()->create();

    Livewire::test(Atendimento::class)
        ->assertSeeHtml('href="'.e(Chat::getUrl(['conversa' => $conversation->id])).'"');
});

it('marks cards as new lead or returning contact with the count of earlier conversations', function () {
    loginAsAttendant();
    $stage = Stage::factory()->create(['name' => 'SDR']);
    $returning = Contact::factory()->create(['name' => 'Mariana Retorno']);
    Conversation::factory()->for($returning)->closed()->create(['opened_at' => now()->subDays(30)]);
    Conversation::factory()->for($returning)->closed()->create(['opened_at' => now()->subDays(10)]);
    Conversation::factory()->for($returning)->for($stage)->create(['opened_at' => now()]);
    Conversation::factory()->for($stage)->create()->contact->update(['name' => 'Bruno Novo']);

    Livewire::test(Atendimento::class)
        ->assertSeeInOrder(['Mariana Retorno', 'Voltou · 2'])
        ->assertSeeInOrder(['Bruno Novo', 'Novo']);
});

it('notifies when a card is moved to another stage, but not when reordered inside the same one', function () {
    loginAsAttendant();
    $source = Stage::factory()->create(['name' => 'SDR', 'position' => 0]);
    $target = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    $moved = Conversation::factory()->for($source)->create();
    $moved->contact->update(['name' => 'Mariana Teixeira']);
    Conversation::factory()->for($source)->create();

    Livewire::test(Atendimento::class)
        ->call('moveConversation', (string) $moved->id, 1, (string) $source->id)
        ->assertNotNotified()
        ->call('moveConversation', (string) $moved->id, 0, (string) $target->id)
        ->assertNotified('Mariana Teixeira movida para ATENDIMENTO');
});

it('refreshes the board on demand from real-time events', function () {
    loginAsAttendant();
    $stage = Stage::factory()->create(['name' => 'Negociação']);
    $component = Livewire::test(Atendimento::class)->assertDontSee('Lead Em Tempo Real');
    Conversation::factory()->for($stage)->for(Contact::factory()->state(['name' => 'Lead Em Tempo Real']))->create();

    $component->call('refreshBoard')->assertSee('Lead Em Tempo Real');
});

it('listens to the team channel of the company and holds refreshes during a drag', function () {
    loginAsAttendant();

    Livewire::test(Atendimento::class)
        ->assertDontSeeHtml('wire:poll')
        ->assertSeeHtml("Echo.private('atendimento.principal')")
        ->assertDontSeeHtml("Echo.private('atendimento')")
        ->assertSeeHtml('dragging')
        ->assertSeeHtml('window.laraRealtime?.connected');
});

it('highlights cards on the board like the chat list', function () {
    loginAsAttendant();
    $stage = Stage::factory()->create();
    Conversation::factory()->for($stage)->create(['unread_count' => 2]);
    Conversation::factory()->for($stage)->create(['handed_off_at' => now()]);

    $html = Livewire::test(Atendimento::class)->html();

    expect(substr_count($html, 'data-attention="message"'))->toBe(1)
        ->and(substr_count($html, 'data-attention="handoff"'))->toBe(1);
});

it('does not show the hand-off highlight on a card dragged back to the ai column', function () {
    loginAsAttendant();
    $ai = Stage::factory()->handledByAi()->create(['position' => 0]);
    Conversation::factory()->for($ai)->create(['handed_off_at' => now()]);

    $html = Livewire::test(Atendimento::class)->html();

    expect($html)->not->toContain('data-attention="handoff"')
        ->and($html)->not->toContain('Transferida pela');
});

it('does not show simulated conversations on the board', function () {
    loginAsAttendant();
    $stage = Stage::factory()->create(['name' => 'SDR']);
    Conversation::factory()->for($stage)->create()->contact->update(['name' => 'Rafaela Ferreira']);
    Conversation::factory()->for($stage)->simulation()
        ->for(Contact::factory()->simulation()->state(['name' => 'Lead Simulado']))->create();

    Livewire::test(Atendimento::class)
        ->assertSee('Rafaela Ferreira')
        ->assertDontSee('Lead Simulado');
});

it('moves a conversation to the top of another stage from the card menu', function () {
    loginAsAttendant();
    $from = Stage::factory()->create(['position' => 0]);
    $to = Stage::factory()->create(['name' => 'Cotação', 'position' => 1]);
    $leftBehind = Conversation::factory()->for($from)->create(['position' => 1]);
    $existing = Conversation::factory()->for($to)->create(['position' => 0]);
    $moving = Conversation::factory()->for($from)->create(['position' => 0]);
    $moving->contact->update(['name' => 'Marina Duarte']);

    Livewire::test(Atendimento::class)
        ->call('moveConversationToStage', $moving->id, $to->id)
        ->assertNotified('Marina Duarte movida para Cotação');

    expect($moving->refresh())->stage_id->toBe($to->id)->position->toBe(0)
        ->and($existing->refresh()->position)->toBe(1)
        ->and($leftBehind->refresh()->position)->toBe(0);
});

it('does not announce a move when the conversation is no longer open', function () {
    loginAsAttendant();
    $from = Stage::factory()->create();
    $to = Stage::factory()->create();
    $closed = Conversation::factory()->for($from)->closed()->create();

    Livewire::test(Atendimento::class)
        ->call('moveConversationToStage', $closed->id, $to->id)
        ->assertOk()
        ->assertNotNotified();

    expect($closed->refresh()->stage_id)->toBe($from->id);
});

it('refuses an inactive or unknown stage from the card menu', function () {
    loginAsAttendant();
    $conversation = Conversation::factory()->create();
    $original = $conversation->stage_id;
    $inactive = Stage::factory()->inactive()->create();

    Livewire::test(Atendimento::class)
        ->call('moveConversationToStage', $conversation->id, $inactive->id)
        ->assertNotFound();

    Livewire::test(Atendimento::class)
        ->call('moveConversationToStage', $conversation->id, 999999)
        ->assertNotFound();

    expect($conversation->refresh()->stage_id)->toBe($original);
});

it('renders one move sheet for the whole board and a menu button on each card', function () {
    loginAsAttendant();
    $first = Stage::factory()->create(['position' => 0]);
    $second = Stage::factory()->create(['position' => 1]);
    $inactive = Stage::factory()->inactive()->create(['position' => 2]);
    $cards = Conversation::factory()->for($first)->count(3)->create();

    $html = Livewire::test(Atendimento::class)
        ->assertSeeHtml('data-move-menu="'.$cards[0]->id.'" data-move-from="'.$first->id.'"')
        ->assertSeeHtml('data-move-menu="'.$cards[2]->id.'" data-move-from="'.$first->id.'"')
        ->assertDontSeeHtml('data-move-target="'.$inactive->id.'"')
        ->html();

    expect(substr_count($html, 'data-move-sheet'))->toBe(1)
        ->and(substr_count($html, 'data-move-target="'.$first->id.'"'))->toBe(1)
        ->and(substr_count($html, 'data-move-target="'.$second->id.'"'))->toBe(1)
        ->and(substr_count($html, 'data-move-menu='))->toBe(3);
});

it('sizes the phone layouts by the visible viewport, with vh only as the fallback', function () {
    $theme = file_get_contents(resource_path('css/filament/admin/theme.css'));
    $rule = substr($theme, (int) strpos($theme, '.lara-screen-h'), 300);

    expect(strpos($rule, '100vh'))->not->toBeFalse()
        ->and(strpos($rule, '100dvh'))->toBeGreaterThan(strpos($rule, '100vh'));

    foreach (['filament/pages/atendimento', 'filament/pages/chat', 'livewire/simulator/simulation-thread'] as $view) {
        $blade = file_get_contents(resource_path("views/{$view}.blade.php"));

        expect($blade)->toContain('lara-screen-h')->not->toContain('100dvh-var(--lara-chrome-h)');
    }
});

it('renders one stage chip per active stage with its open conversation count', function () {
    loginAsAttendant();
    $busy = Stage::factory()->create(['name' => 'COTACAO', 'position' => 0]);
    $empty = Stage::factory()->create(['name' => 'RESERVA', 'position' => 1]);
    $inactive = Stage::factory()->inactive()->create(['position' => 2]);
    Conversation::factory()->for($busy)->count(2)->create();
    Conversation::factory()->for($busy)->closed()->create();

    Livewire::test(Atendimento::class)
        ->assertSeeHtml('data-stage-chip="'.$busy->id.'" data-stage-chip-count="2"')
        ->assertSeeHtml('data-stage-chip="'.$empty->id.'" data-stage-chip-count="0"')
        ->assertDontSeeHtml('data-stage-chip="'.$inactive->id.'"');
});

it('flags only the stages holding a conversation that needs attention', function () {
    loginAsAttendant();
    $waiting = Stage::factory()->create(['position' => 0]);
    $calm = Stage::factory()->create(['position' => 1]);
    $ai = Stage::factory()->handledByAi()->create(['position' => 2]);
    Conversation::factory()->for($waiting)->assignedTo(User::factory()->create())->create(['unread_count' => 2]);
    Conversation::factory()->for($calm)->assignedTo(User::factory()->create())->create(['unread_count' => 0]);
    Conversation::factory()->for($ai)->create(['unread_count' => 3]);

    $html = Livewire::test(Atendimento::class)
        ->assertSeeHtml('data-stage-chip="'.$waiting->id.'" data-stage-chip-count="1" data-stage-chip-attention="yes"')
        ->html();

    expect(substr_count($html, 'data-stage-chip-attention="yes"'))->toBe(1);
});
