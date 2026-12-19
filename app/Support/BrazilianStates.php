<?php

namespace App\Support;

use Illuminate\Support\Str;

final class BrazilianStates
{
    /** @var array<string, string> */
    private const NAMES = [
        'AC' => 'Acre', 'AL' => 'Alagoas', 'AP' => 'Amapá', 'AM' => 'Amazonas', 'BA' => 'Bahia',
        'CE' => 'Ceará', 'DF' => 'Distrito Federal', 'ES' => 'Espírito Santo', 'GO' => 'Goiás',
        'MA' => 'Maranhão', 'MT' => 'Mato Grosso', 'MS' => 'Mato Grosso do Sul', 'MG' => 'Minas Gerais',
        'PA' => 'Pará', 'PB' => 'Paraíba', 'PR' => 'Paraná', 'PE' => 'Pernambuco', 'PI' => 'Piauí',
        'RJ' => 'Rio de Janeiro', 'RN' => 'Rio Grande do Norte', 'RS' => 'Rio Grande do Sul',
        'RO' => 'Rondônia', 'RR' => 'Roraima', 'SC' => 'Santa Catarina', 'SP' => 'São Paulo',
        'SE' => 'Sergipe', 'TO' => 'Tocantins',
    ];

    /** @var array<string, list<int>> */
    private const AREA_CODES = [
        'SP' => [11, 12, 13, 14, 15, 16, 17, 18, 19],
        'RJ' => [21, 22, 24],
        'ES' => [27, 28],
        'MG' => [31, 32, 33, 34, 35, 37, 38],
        'PR' => [41, 42, 43, 44, 45, 46],
        'SC' => [47, 48, 49],
        'RS' => [51, 53, 54, 55],
        'DF' => [61],
        'GO' => [62, 64],
        'TO' => [63],
        'MT' => [65, 66],
        'MS' => [67],
        'AC' => [68],
        'RO' => [69],
        'BA' => [71, 73, 74, 75, 77],
        'SE' => [79],
        'PE' => [81, 87],
        'AL' => [82],
        'PB' => [83],
        'RN' => [84],
        'CE' => [85, 88],
        'PI' => [86, 89],
        'PA' => [91, 93, 94],
        'AM' => [92, 97],
        'RR' => [95],
        'AP' => [96],
        'MA' => [98, 99],
    ];

    /**
     * Two-letter state of a canonical phone (+55 then area code); null outside Brazil or for an unknown area code.
     */
    public static function fromPhone(string $canonical): ?string
    {
        if (preg_match('/^\+55(\d{2})/', $canonical, $match) !== 1) {
            return null;
        }

        $ddd = (int) $match[1];

        foreach (self::AREA_CODES as $uf => $codes) {
            if (in_array($ddd, $codes, true)) {
                return $uf;
            }
        }

        return null;
    }

    /**
     * The state written as free text (LaraTransfer): the abbreviation, or the full name without
     * caring for case or accents; anything else is null.
     */
    public static function fromText(?string $text): ?string
    {
        $text = trim((string) $text);

        if ($text === '') {
            return null;
        }

        $upper = mb_strtoupper($text);

        if (isset(self::NAMES[$upper])) {
            return $upper;
        }

        $key = mb_strtolower(Str::ascii($text));

        foreach (self::NAMES as $uf => $name) {
            if (mb_strtolower(Str::ascii($name)) === $key) {
                return $uf;
            }
        }

        return null;
    }

    /**
     * @return array<string, string> abbreviation => name
     */
    public static function all(): array
    {
        return self::NAMES;
    }
}
