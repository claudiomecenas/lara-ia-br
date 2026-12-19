<?php

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;

beforeEach(function () {
    $stage = Stage::factory()->create(['name' => 'ATENDIMENTO']);
    $owner = User::factory()->create(['name' => 'Ingrid da Seu Transfer']);
    Conversation::factory()->legacy()->for($stage)->create(['jetsales_status' => 'open', 'assigned_user_id' => $owner->id]);
    $busy = Contact::factory()->create();
    Conversation::factory()->for($busy)->for($stage)->create();
    Conversation::factory()->legacy()->for($busy)->for($stage)->create(['jetsales_status' => 'open']);
});

it('shows what would reach the board without changing anything', function () {
    $this->artisan('legacy:promote-open', ['--dry-run' => true])
        ->expectsOutputToContain('Atendimentos abertos no JetSales (candidatos): 2')
        ->expectsOutputToContain('Levados ao quadro: 1')
        ->expectsOutputToContain('Ficaram no legado: 1')
        ->expectsOutputToContain('Contato já tem conversa aberta no Lara Atende: 1')
        ->expectsOutputToContain('ATENDIMENTO: 1')
        ->expectsOutputToContain('Ingrid da Seu Transfer: 1')
        ->expectsOutputToContain('Modo de teste: nada foi alterado')
        ->assertExitCode(0);

    expect(Conversation::legacyOnly()->count())->toBe(2);
});

it('brings the open tickets to the board', function () {
    $this->artisan('legacy:promote-open')
        ->expectsOutputToContain('Levados ao quadro: 1')
        ->doesntExpectOutputToContain('Modo de teste')
        ->assertExitCode(0);

    expect(Conversation::legacyOnly()->count())->toBe(1)
        ->and(Conversation::query()->open()->count())->toBe(2);
});

it('says how many days of activity it asked for and what stayed for being inactive', function () {
    $stage = Stage::query()->where('name', 'ATENDIMENTO')->firstOrFail();
    Conversation::factory()->legacy()->for($stage)->create(['jetsales_status' => 'open', 'last_message_at' => now()->subDays(40), 'closed_at' => now()->subDays(40)]);

    $this->artisan('legacy:promote-open', ['--dry-run' => true])
        ->expectsOutputToContain('Com mensagem nos últimos 15 dias (a etapa LOGISTICA entra inteira)')
        ->expectsOutputToContain('Sem movimento no período: 1')
        ->assertExitCode(0);

    $this->artisan('legacy:promote-open', ['--dry-run' => true, '--days' => '60'])
        ->expectsOutputToContain('Com mensagem nos últimos 60 dias')
        ->expectsOutputToContain('Levados ao quadro: 2')
        ->assertExitCode(0);

    $this->artisan('legacy:promote-open', ['--dry-run' => true, '--days' => '0'])
        ->expectsOutputToContain('Sem filtro de data: todos os atendimentos abertos')
        ->assertExitCode(0);

    $this->artisan('legacy:promote-open', ['--days' => 'abc'])
        ->expectsOutputToContain('--days precisa ser um número de dias (0 leva todos)')
        ->assertExitCode(1);
});
