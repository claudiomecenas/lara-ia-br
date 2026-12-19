<?php

use App\Support\JetSales\LegacyCsv;
use Tests\Support\JetSalesBackup;

it('reads rows by the header, ignoring the BOM', function () {
    $directory = JetSalesBackup::write([JetSalesBackup::ticket(['id' => '700009', 'queueId' => ''])], []);

    $rows = iterator_to_array((new LegacyCsv($directory.'/tickets.csv', JetSalesBackup::TICKET_COLUMNS))->rows(), false);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['id'])->toBe('700009')
        ->and($rows[0]['queueId'])->toBe('')
        ->and(array_keys($rows[0]))->toBe(JetSalesBackup::TICKET_COLUMNS);
});

it('keeps quoted text with separators, quotes and line breaks whole', function () {
    $body = "*Ingrid - Seu Transfer*:\nR\$431 no PIX; ou \"cartão\"\n\nAté 5x";
    $directory = JetSalesBackup::write([], [JetSalesBackup::message(['body' => $body]), JetSalesBackup::message(['body' => 'segunda'])]);

    $rows = iterator_to_array((new LegacyCsv($directory.'/messages.csv', JetSalesBackup::MESSAGE_COLUMNS))->rows(), false);

    expect($rows)->toHaveCount(2)
        ->and($rows[0]['body'])->toBe($body)
        ->and($rows[1]['body'])->toBe('segunda');
});

it('skips and counts lines with the wrong number of columns', function () {
    $raw = "8611bda3-0000-4000-8000-000000000001;700001;500001;1 pessoa, 1 mala, São\nPaulo\n(Aeroporto) e Rua Inventada;false;chat;;3;2024-03-05T14:31:00.000Z;sobra\n";
    $directory = JetSalesBackup::write([], [JetSalesBackup::message(['body' => 'boa'])], $raw);
    $csv = new LegacyCsv($directory.'/messages.csv', JetSalesBackup::MESSAGE_COLUMNS);

    $rows = iterator_to_array($csv->rows(), false);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['body'])->toBe('boa')
        ->and($csv->malformed)->toBe(3);
});

it('ignores blank lines without counting them as malformed', function () {
    $directory = JetSalesBackup::write([], [JetSalesBackup::message()], "\n\n");
    $csv = new LegacyCsv($directory.'/messages.csv', JetSalesBackup::MESSAGE_COLUMNS);

    expect(iterator_to_array($csv->rows(), false))->toHaveCount(1)
        ->and($csv->malformed)->toBe(0);
});

it('refuses a missing file', function () {
    new LegacyCsv('/tmp/nao-existe/tickets.csv', ['id']);
})->throws(InvalidArgumentException::class, 'Arquivo não encontrado: /tmp/nao-existe/tickets.csv');

it('refuses a file without a required column', function () {
    $directory = sys_get_temp_dir().'/jetsales-backup-'.uniqid();
    mkdir($directory);
    JetSalesBackup::writeFile($directory.'/tickets.csv', ['id', 'contactId'], [['id' => '1', 'contactId' => '2']]);

    iterator_to_array((new LegacyCsv($directory.'/tickets.csv', ['id', 'contactId', 'status']))->rows());
})->throws(InvalidArgumentException::class, 'Coluna obrigatória ausente em tickets.csv: status');

it('refuses an empty file', function () {
    $path = sys_get_temp_dir().'/jetsales-empty-'.uniqid().'.csv';
    file_put_contents($path, '');

    iterator_to_array((new LegacyCsv($path, ['id']))->rows());
})->throws(InvalidArgumentException::class, 'Coluna obrigatória ausente em');

it('reads the rows sorted by a column, keeping the file order on ties', function () {
    $directory = JetSalesBackup::write([], [
        JetSalesBackup::message(['body' => "c\nduas linhas", 'createdAt' => '2024-03-05T14:31:00.900Z']),
        JetSalesBackup::message(['body' => 'a', 'createdAt' => '2024-03-05T14:31:00.100Z']),
        JetSalesBackup::message(['body' => 'b1', 'createdAt' => '2024-03-05T14:31:00.450Z']),
        JetSalesBackup::message(['body' => 'b2', 'createdAt' => '2024-03-05T14:31:00.450Z']),
    ], "linha;quebrada\n");
    $csv = new LegacyCsv($directory.'/messages.csv', JetSalesBackup::MESSAGE_COLUMNS);

    $bodies = array_column(iterator_to_array($csv->rowsSortedBy('createdAt'), false), 'body');

    expect($bodies)->toBe(['a', 'b1', 'b2', "c\nduas linhas"])
        ->and($csv->malformed)->toBe(1);
});
