<?php

use App\Support\BrazilianStates;

it('resolves the state by the area code', function (string $phone, ?string $uf) {
    expect(BrazilianStates::fromPhone($phone))->toBe($uf);
})->with([
    ['+5511987654321', 'SP'],
    ['+5579987654321', 'SE'],
    ['+5561987654321', 'DF'],
    ['+5592987654321', 'AM'],
    ['+5551987654321', 'RS'],
    ['+5520987654321', null],
    ['+14155550100', null],
]);

it('lists the 27 states', function () {
    expect(BrazilianStates::all())->toHaveCount(27)
        ->and(BrazilianStates::all()['SP'])->toBe('São Paulo');
});

it('reads the state from free text, by abbreviation or by name', function (?string $text, ?string $uf) {
    expect(BrazilianStates::fromText($text))->toBe($uf);
})->with([
    ['SP', 'SP'],
    ['sp', 'SP'],
    [' rj ', 'RJ'],
    ['São Paulo', 'SP'],
    ['sao paulo', 'SP'],
    ['ESPÍRITO SANTO', 'ES'],
    ['Rio Grande do Sul', 'RS'],
    ['XX', null],
    ['Sampa', null],
    ['', null],
    [null, null],
]);
