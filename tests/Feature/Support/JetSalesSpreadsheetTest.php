<?php

use App\Support\JetSales\JetSalesSpreadsheet;
use Tests\Support\JetSalesSpreadsheetFactory;

afterEach(fn () => JetSalesSpreadsheetFactory::cleanup());

function jetLine(string $id, string $number): array
{
    return [$id, 'Ana Lima', $number, 'ana@exemplo.test', '', 'Ana', 'true', 'true', '0', '1', '45502.52015'];
}

it('reads rows by header, pads short rows and ignores empty trailing rows', function () {
    $path = JetSalesSpreadsheetFactory::make([
        jetLine('1', '5511987654321'),
        jetLine('2', '14155550100'),
        [], ['', ''], [null],
    ]);

    $rows = iterator_to_array(JetSalesSpreadsheet::rows($path), false);

    expect($rows)->toHaveCount(2)
        ->and($rows[0]['number'])->toBe('5511987654321')
        ->and($rows[0]['createdAt'])->toBe('45502.52015')
        ->and($rows[0]['funnels'])->toBeNull()
        ->and($rows[1]['id'])->toBe('2');
});

it('fails when a required column is missing', function () {
    $header = array_values(array_diff(JetSalesSpreadsheetFactory::HEADER, ['number']));
    $path = JetSalesSpreadsheetFactory::make([], $header);

    iterator_to_array(JetSalesSpreadsheet::rows($path));
})->throws(InvalidArgumentException::class, 'Coluna obrigatória ausente na planilha: number');
