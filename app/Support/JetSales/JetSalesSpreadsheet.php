<?php

namespace App\Support\JetSales;

use DateTimeInterface;
use Generator;
use InvalidArgumentException;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Reads the JetSales contacts export (.xlsx) as column => text rows, keyed by the header.
 * A sheet without a header row is refused like a missing column.
 */
final class JetSalesSpreadsheet
{
    private const array REQUIRED = ['id', 'name', 'number', 'email', 'pushname', 'isGroup', 'createdAt'];

    /**
     * @return Generator<int, array<string, string|null>>
     */
    public static function rows(string $path): Generator
    {
        $reader = new Reader;
        $reader->open($path);

        try {
            $header = null;
            $index = 0;

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $values = array_map(self::text(...), $row->toArray());

                    if ($header === null) {
                        $header = array_map(fn (?string $name): string => trim((string) $name), $values);

                        foreach (self::REQUIRED as $column) {
                            if (! in_array($column, $header, true)) {
                                throw new InvalidArgumentException("Coluna obrigatória ausente na planilha: {$column}");
                            }
                        }

                        continue;
                    }

                    if (array_filter($values, fn (?string $value): bool => $value !== null) === []) {
                        continue;
                    }

                    $assoc = [];
                    foreach ($header as $position => $name) {
                        if ($name !== '') {
                            $assoc[$name] = $values[$position] ?? null;
                        }
                    }

                    yield $index++ => $assoc;
                }

                break;
            }

            if ($header === null) {
                throw new InvalidArgumentException('A planilha está vazia: falta o cabeçalho');
            }
        } finally {
            $reader->close();
        }
    }

    private static function text(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            $epoch = (float) $value->format('U');

            return rtrim(rtrim(sprintf('%.8F', $epoch / 86400 + 25569), '0'), '.');
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            return rtrim(rtrim(sprintf('%.8F', $value), '0'), '.');
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
