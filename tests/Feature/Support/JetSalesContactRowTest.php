<?php

use App\Support\JetSales\JetSalesContactRow;

function jetRow(array $overrides = []): JetSalesContactRow
{
    return JetSalesContactRow::from(array_merge([
        'id' => '10', 'name' => 'Ana Lima', 'number' => '5511987654321', 'email' => '',
        'pushname' => '', 'isGroup' => '0', 'createdAt' => '45502.52015',
    ], $overrides));
}

it('adds the ninth digit to Brazilian numbers', function () {
    expect(jetRow(['number' => '551187654321'])->phone)->toBe('+5511987654321');
});

it('keeps foreign numbers with a plus', function () {
    expect(jetRow(['number' => '14155550100'])->phone)->toBe('+14155550100');
});

it('skips invalid phones and groups', function () {
    $invalid = jetRow(['number' => '0']);
    expect($invalid->phone)->toBeNull()->and($invalid->skipReason)->toBe('invalid_phone');

    $group = jetRow(['isGroup' => '1']);
    expect($group->skipReason)->toBe('group');
    expect(jetRow()->skipReason)->toBeNull()->and(jetRow()->jetsalesId)->toBe(10);
});

it('uses a useful name, then the pushname, then the formatted phone', function () {
    expect(jetRow()->name)->toBe('Ana Lima')->and(jetRow()->nameIsUseful)->toBeTrue();

    $push = jetRow(['name' => '5511987654321', 'pushname' => 'Aninha']);
    expect($push->name)->toBe('Aninha')->and($push->nameIsUseful)->toBeTrue();

    $none = jetRow(['name' => '~~♡', 'pushname' => '~']);
    expect($none->name)->toBe('+55 (11) 98765-4321')->and($none->nameIsUseful)->toBeFalse();
});

it('treats names with only symbols or emoji as not useful', function (string $name) {
    $row = jetRow(['name' => $name, 'pushname' => '']);

    expect($row->nameIsUseful)->toBeFalse()->and($row->name)->toBe('+55 (11) 98765-4321');
})->with(['~~♡', '.', '-✈️']);

it('cuts names longer than 150 characters', function () {
    $row = jetRow(['name' => str_repeat('a', 200)]);

    expect(mb_strlen($row->name))->toBe(150);
});

it('normalizes and validates the email', function () {
    expect(jetRow(['email' => ' Ana@Exemplo.TEST '])->email)->toBe('ana@exemplo.test');

    $bad = jetRow(['email' => 'bom dia']);
    expect($bad->email)->toBeNull()->and($bad->emailDiscarded)->toBeTrue();

    $empty = jetRow(['email' => '']);
    expect($empty->email)->toBeNull()->and($empty->emailDiscarded)->toBeFalse();
});

it('discards emails longer than 255 characters', function () {
    $row = jetRow(['email' => str_repeat('a', 245).'@exemplo.test']);

    expect($row->email)->toBeNull()->and($row->emailDiscarded)->toBeTrue();
});

it('converts the Excel serial to UTC', function () {
    expect(jetRow()->createdAt?->format('Y-m-d H:i'))->toBe('2024-07-29 12:29');
});

it('returns null createdAt when empty or not numeric', function (string $value) {
    expect(jetRow(['createdAt' => $value])->createdAt)->toBeNull();
})->with(['', 'abc']);

it('returns null createdAt for serials that are not plausible', function (string $value) {
    expect(jetRow(['createdAt' => $value])->createdAt)->toBeNull();
})->with(['-5', '1e400', '25000', '99999', 'INF', 'NAN']);
