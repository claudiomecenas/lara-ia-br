<?php

use App\Support\PhoneNormalizer;

it('normalizes brazilian numbers to e164 with the ninth digit', function (?string $raw, ?string $expected) {
    expect(PhoneNormalizer::key($raw))->toBe($expected);
})->with([
    'meta wa_id with 13 digits' => ['+5511987654321', '+5511987654321'],
    'meta wa_id without the ninth digit' => ['+551187654321', '+5511987654321'],
    'local mobile with 8 digits' => ['(11) 8765-4321', '+5511987654321'],
    'local mobile with 9 digits' => ['11 98765-4321', '+5511987654321'],
    'landline keeps 8 digits' => ['1133334444', '+551133334444'],
    'landline with country code' => ['551133334444', '+551133334444'],
    'with 00 prefix' => ['005511987654321', '+5511987654321'],
    'foreign number with plus' => ['+14155552671', '+14155552671'],
    'foreign number with 00' => ['0014155552671', '+14155552671'],
    'too short' => ['+55119', null],
    'too short foreign' => ['+123', null],
    'local starting with 1' => ['1112345678', null],
    'other country without prefix' => ['4915112345678', null],
    'empty' => ['', null],
    'null' => [null, null],
]);

it('formats canonical numbers for display', function () {
    expect(PhoneNormalizer::format('+5511987654321'))->toBe('+55 (11) 98765-4321')
        ->and(PhoneNormalizer::format('+551133334444'))->toBe('+55 (11) 3333-4444')
        ->and(PhoneNormalizer::format('+14155552671'))->toBe('+14155552671')
        ->and(PhoneNormalizer::format(null))->toBeNull();
});

it('extracts digits', function () {
    expect(PhoneNormalizer::digits('+55 (11) 98765-4321'))->toBe('5511987654321')
        ->and(PhoneNormalizer::digits(null))->toBe('');
});
