<?php

use App\Actions\Legacy\ImportJetSalesLegacy;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use App\Support\JetSales\LegacyImportReport;
use Illuminate\Database\QueryException;
use Tests\Support\JetSalesBackup;

beforeEach(function () {
    foreach (['SDR', 'ATENDIMENTO', 'FOLLOW UP', 'LOGISTICA', 'Legado Analisar'] as $position => $name) {
        Stage::factory()->create(['name' => $name, 'position' => $position]);
    }

    foreach (['ingrid' => 'Ingrid da Seu Transfer', 'aliah' => 'Aliah da Seu Transfer', 'felipe' => 'Felipe COO da Seu Transfer', 'mecenas' => 'Claudio CEO da Seu Transfer'] as $local => $name) {
        User::factory()->create(['name' => $name, 'email' => "{$local}@seutransfer.com.br"]);
    }

    Contact::factory()->create(['jetsales_id' => 500001, 'jetsales_data' => [['id' => '500001']]]);

    $this->backup = fn (): string => JetSalesBackup::write([
        JetSalesBackup::ticket(),
        JetSalesBackup::ticket(['id' => '700002', 'status' => 'open', 'closedAt' => '', 'queueId' => '', 'userId' => '']),
        JetSalesBackup::ticket(['id' => '700003', 'contactId' => '599999']),
    ], [
        JetSalesBackup::message(['body' => 'Olá']),
        JetSalesBackup::message(['fromMe' => 'true', 'body' => "*Ingrid - Seu Transfer*:\nBom dia!"]),
        JetSalesBackup::message(['fromMe' => 'true', 'body' => 'Mensagem automática']),
        JetSalesBackup::message(['mediaType' => 'reaction', 'body' => '👍']),
        JetSalesBackup::message(['ticketId' => '700003']),
    ]);
});

it('imports the backup and prints the report', function () {
    $this->artisan('legacy:import-jetsales', ['directory' => ($this->backup)()])
        ->expectsOutputToContain('Atendimentos lidos: 3')
        ->expectsOutputToContain('Criados: 2')
        ->expectsOutputToContain('Atualizados: 0')
        ->expectsOutputToContain('Já no quadro (não tocados): 0')
        ->expectsOutputToContain('Pulados: 1')
        ->expectsOutputToContain('Contato não encontrado no Lara Atende: 1')
        ->expectsOutputToContain('ATENDIMENTO: 1')
        ->expectsOutputToContain('Legado Analisar: 1')
        ->expectsOutputToContain('Ingrid da Seu Transfer: 1')
        ->expectsOutputToContain('Sem responsável: 1')
        ->expectsOutputToContain('Fechado: 1')
        ->expectsOutputToContain('Aberto: 1')
        ->expectsOutputToContain('Mensagens lidas: 5')
        ->expectsOutputToContain('Novas: 3')
        ->expectsOutputToContain('Já importadas: 0')
        ->expectsOutputToContain('Puladas: 2')
        ->expectsOutputToContain('Reação: 1')
        ->expectsOutputToContain('De atendimento pulado: 1')
        ->expectsOutputToContain('Sem assinatura: 1')
        ->doesntExpectOutputToContain('Modo de teste')
        ->assertExitCode(0);

    expect(Conversation::legacyOnly()->count())->toBe(2)
        ->and(Message::query()->count())->toBe(3);
});

it('writes nothing in dry run and says so', function () {
    $this->artisan('legacy:import-jetsales', ['directory' => ($this->backup)(), '--dry-run' => true])
        ->expectsOutputToContain('Atendimentos lidos: 3')
        ->expectsOutputToContain('Novas: 3')
        ->expectsOutputToContain('Modo de teste: nada foi gravado')
        ->assertExitCode(0);

    expect(Conversation::withLegacy()->count())->toBe(0)
        ->and(Message::query()->count())->toBe(0);
});

it('formats large numbers the Brazilian way', function () {
    $report = new LegacyImportReport;
    $report->ticketsRead = 8294;
    $report->messagesRead = 280692;
    $this->mock(ImportJetSalesLegacy::class)->shouldReceive('handle')->andReturn($report);

    $this->artisan('legacy:import-jetsales', ['directory' => sys_get_temp_dir()])
        ->expectsOutputToContain('Atendimentos lidos: 8.294')
        ->expectsOutputToContain('Mensagens lidas: 280.692')
        ->assertExitCode(0);
});

it('fails for a folder that does not exist', function () {
    $this->artisan('legacy:import-jetsales', ['directory' => '/tmp/pasta-que-nao-existe'])
        ->expectsOutputToContain('Pasta não encontrada: /tmp/pasta-que-nao-existe')
        ->assertExitCode(1);
});

it('fails with the reason when a file, a stage or a user is missing', function () {
    $directory = ($this->backup)();
    Stage::query()->where('name', 'LOGISTICA')->delete();

    $this->artisan('legacy:import-jetsales', ['directory' => $directory])
        ->expectsOutputToContain('Etapa não encontrada: LOGISTICA')
        ->assertExitCode(1);

    unlink($directory.'/tickets.csv');

    $this->artisan('legacy:import-jetsales', ['directory' => $directory])
        ->expectsOutputToContain('Arquivo não encontrado: '.$directory.'/tickets.csv')
        ->assertExitCode(1);

    expect(Conversation::withLegacy()->count())->toBe(0);
});

it('explains that a database failure can be resumed', function () {
    $this->mock(ImportJetSalesLegacy::class)->shouldReceive('handle')
        ->andThrow(new QueryException('pgsql', 'insert into messages', [], new RuntimeException('falha')));

    $this->artisan('legacy:import-jetsales', ['directory' => sys_get_temp_dir()])
        ->expectsOutputToContain('Rode o comando de novo')
        ->assertExitCode(1);
});
