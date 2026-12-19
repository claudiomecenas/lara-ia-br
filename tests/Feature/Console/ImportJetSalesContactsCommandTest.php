<?php

use App\Actions\Contacts\ImportJetSalesContacts;
use App\Models\Contact;
use Illuminate\Database\QueryException;
use OpenSpout\Writer\XLSX\Writer;
use Tests\Support\JetSalesSpreadsheetFactory;

afterEach(fn () => JetSalesSpreadsheetFactory::cleanup());

/**
 * @return list<string>
 */
function jetsalesSheetLine(string $id, string $number, string $name, string $isGroup = '0'): array
{
    return [$id, $name, $number, '', '', $name, 'true', 'true', $isGroup, '1', '45502.52015'];
}

function jetsalesSheet(): string
{
    return JetSalesSpreadsheetFactory::make([
        jetsalesSheetLine('1', '5511987654321', 'Ana Lima'),
        jetsalesSheetLine('2', '5521912345678', 'Bruno Dias'),
        jetsalesSheetLine('3', '120363000000000001', 'Grupo da Família', '1'),
    ]);
}

it('imports the spreadsheet and prints the report', function () {
    $this->artisan('contacts:import-jetsales', ['file' => jetsalesSheet()])
        ->expectsOutputToContain('Lidos: 3')
        ->expectsOutputToContain('Criados: 2')
        ->expectsOutputToContain('Enriquecidos: 0')
        ->expectsOutputToContain('120363000000000001')
        ->doesntExpectOutputToContain('Modo de teste')
        ->assertExitCode(0);

    expect(Contact::count())->toBe(2);
});

it('writes nothing in dry run', function () {
    $this->artisan('contacts:import-jetsales', ['file' => jetsalesSheet(), '--dry-run' => true])
        ->expectsOutputToContain('Criados: 2')
        ->expectsOutputToContain('Modo de teste: nada foi gravado')
        ->assertExitCode(0);

    expect(Contact::count())->toBe(0);
});

it('fails when the file does not exist', function () {
    $this->artisan('contacts:import-jetsales', ['file' => '/tmp/nao-existe-'.uniqid().'.xlsx'])
        ->expectsOutputToContain('Arquivo não encontrado')
        ->assertExitCode(1);
});

it('fails when a required column is missing', function () {
    $header = array_values(array_diff(JetSalesSpreadsheetFactory::HEADER, ['createdAt']));
    $path = JetSalesSpreadsheetFactory::make([jetsalesSheetLine('1', '5511987654321', 'Ana Lima')], $header);

    $this->artisan('contacts:import-jetsales', ['file' => $path])
        ->expectsOutputToContain('Coluna obrigatória ausente na planilha: createdAt')
        ->assertExitCode(1);

    expect(Contact::count())->toBe(0);
});

it('fails when the spreadsheet has no header row', function () {
    $path = sys_get_temp_dir().'/jetsales-vazia-'.uniqid().'.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->close();

    try {
        $this->artisan('contacts:import-jetsales', ['file' => $path])
            ->expectsOutputToContain('A planilha está vazia: falta o cabeçalho')
            ->assertExitCode(1);
    } finally {
        unlink($path);
    }
});

it('reports the oldest and newest dates', function () {
    $path = JetSalesSpreadsheetFactory::make([
        ['1', 'Ana Lima', '5511987654321', '', '', 'Ana Lima', 'true', 'true', '0', '1', '45502.52015'],
        ['2', 'Bruno Dias', '5521912345678', '', '', 'Bruno Dias', 'true', 'true', '0', '1', '45800'],
    ]);

    $this->artisan('contacts:import-jetsales', ['file' => $path, '--dry-run' => true])
        // The spreadsheet is in UTC; the report shows São Paulo dates (midnight UTC of the 23rd is still the 22nd).
        ->expectsOutputToContain('Datas: de 29/07/2024 a 22/05/2025')
        ->assertExitCode(0);
});

it('explains a database error and exits with failure', function () {
    $this->mock(ImportJetSalesContacts::class)
        ->shouldReceive('handle')
        ->andThrow(new QueryException('pgsql', 'insert into contacts', [], new Exception('boom')));

    $this->artisan('contacts:import-jetsales', ['file' => jetsalesSheet()])
        ->expectsOutputToContain('Erro no banco durante a importação; os lotes anteriores foram gravados. Rode o comando de novo: ele continua de onde parou.')
        ->assertExitCode(1);
});
