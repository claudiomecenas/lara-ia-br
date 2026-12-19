<?php

use App\Actions\Contacts\SyncLaraTransferClients as SyncClients;
use App\Models\Contact;
use App\Services\LaraTransfer\LaraTransferClient;
use App\Services\LaraTransfer\LaraTransferClientRow;
use App\Services\LaraTransfer\UnconfiguredLaraTransferClient;
use Illuminate\Console\Scheduling\Schedule;
use Tests\Support\FakeLaraTransferClient;

function commandRow(int $id, string $phone): LaraTransferClientRow
{
    return new LaraTransferClientRow($id, 'Cliente Exemplo', $phone, $phone, null, null, null, null, 1);
}

it('warns and writes nothing when LaraTransfer is not configured', function () {
    app()->instance(LaraTransferClient::class, new UnconfiguredLaraTransferClient);

    $this->artisan('laratransfer:sync-clients')
        ->expectsOutputToContain('LaraTransfer não configurado.')
        ->assertExitCode(0);

    expect(Contact::count())->toBe(0);
});

it('prints the report of the run', function () {
    app()->instance(LaraTransferClient::class, (new FakeLaraTransferClient)->withClientRows([commandRow(1, '+5511988029000')]));

    $this->artisan('laratransfer:sync-clients')
        ->expectsTable(['Item', 'Quantidade'], [
            ['Clientes lidos', 1],
            ['Contatos marcados', 0],
            ['Contatos criados', 1],
            ['E-mails acrescentados', 0],
            ['E-mails em outro contato', 0],
            ['Telefone inválido', 0],
            ['Telefone repetido', 0],
            ['Marcas retiradas', 0],
            ['Mesmo contato', 0],
            ['Telefone diferente no LaraTransfer', 0],
            ['Telefones trocados', 0],
            ['Trocas aguardando conversa fechar', 0],
            ['Possíveis duplicados', 0],
        ])
        ->assertExitCode(0);

    expect(Contact::client()->count())->toBe(1);
});

it('writes nothing on a dry run', function () {
    app()->instance(LaraTransferClient::class, (new FakeLaraTransferClient)->withClientRows([commandRow(1, '+5511988029000')]));

    $this->artisan('laratransfer:sync-clients --dry-run')
        ->expectsOutputToContain('Simulação: nada foi gravado.')
        ->assertExitCode(0);

    expect(Contact::count())->toBe(0);
});

it('fails without writing when a page cannot be read', function () {
    app()->instance(LaraTransferClient::class, (new FakeLaraTransferClient)
        ->withClientRows([commandRow(1, '+5511988029000'), commandRow(2, '+5511988029001')], perPage: 1)
        ->failingOnPage(2));

    $this->artisan('laratransfer:sync-clients')
        ->expectsOutputToContain('falhou; nada foi gravado')
        ->assertExitCode(1);

    expect(Contact::count())->toBe(0);
});

it('says the sync stopped partway on a failure that is not a read failure', function () {
    app()->instance(LaraTransferClient::class, new FakeLaraTransferClient);
    $this->mock(SyncClients::class)->shouldReceive('handle')->andThrow(new RuntimeException('falha ao gravar'));

    $this->artisan('laratransfer:sync-clients')
        ->expectsOutputToContain('falhou no meio; alguns contatos podem já ter sido atualizados')
        ->assertExitCode(1);
});

it('is scheduled every night at 2:30 São Paulo time', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'laratransfer:sync-clients'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('30 2 * * *')
        ->and($event->timezone)->toBe(config('app.display_timezone'))
        ->and($event->withoutOverlapping)->toBeTrue();
});
