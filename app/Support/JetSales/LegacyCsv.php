<?php

namespace App\Support\JetSales;

use Generator;
use InvalidArgumentException;

/**
 * Streams one CSV of the JetSales backup (`;` separated, UTF-8 with BOM, quoted text with line
 * breaks) as column => value rows. Lines with the wrong number of columns are skipped and counted.
 */
final class LegacyCsv
{
    /** Lines skipped for having the wrong number of columns; final after `rows()` is consumed. */
    public int $malformed = 0;

    /**
     * @param  list<string>  $required
     */
    public function __construct(private readonly string $path, private readonly array $required)
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new InvalidArgumentException("Arquivo não encontrado: {$path}");
        }

        // Fails here, before anything is read or written, when a used column is missing.
        $handle = $this->open();

        try {
            $this->header(fgetcsv($handle, null, ';', '"', ''));
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return Generator<int, array<string, string>>
     */
    public function rows(): Generator
    {
        $handle = $this->open();

        try {
            $header = $this->header(fgetcsv($handle, null, ';', '"', ''));
            $this->malformed = 0;

            while (($line = fgetcsv($handle, null, ';', '"', '')) !== false) {
                $row = $this->row($header, $line);

                if ($row !== null) {
                    yield $row;
                }
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * The same rows ordered by one column (compared as text; ties keep the file order). The file
     * is read twice: once to learn where each row starts, then row by row in order, so only the
     * sort keys stay in memory.
     *
     * @return Generator<int, array<string, string>>
     */
    public function rowsSortedBy(string $column): Generator
    {
        $handle = $this->open();

        try {
            $header = $this->header(fgetcsv($handle, null, ';', '"', ''));
            $this->malformed = 0;
            $keys = [];
            $offsets = [];

            while (true) {
                $offset = ftell($handle);
                $line = fgetcsv($handle, null, ';', '"', '');

                if ($line === false || $offset === false) {
                    break;
                }

                $row = $this->row($header, $line);

                if ($row !== null) {
                    $keys[] = $row[$column] ?? '';
                    $offsets[] = $offset;
                }
            }

            asort($keys, SORT_STRING);
            $malformed = $this->malformed;

            foreach (array_keys($keys) as $position) {
                fseek($handle, $offsets[$position]);
                $row = $this->row($header, fgetcsv($handle, null, ';', '"', ''));

                if ($row !== null) {
                    yield $row;
                }
            }

            $this->malformed = $malformed;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  list<string>  $header
     * @param  list<string|null>|false  $line
     * @return array<string, string>|null null for a blank line or one with the wrong number of columns (counted)
     */
    private function row(array $header, array|false $line): ?array
    {
        if ($line === false || $line === [null]) {
            return null;
        }

        if (count($line) !== count($header)) {
            $this->malformed++;

            return null;
        }

        $row = [];
        foreach ($header as $position => $name) {
            $row[$name] = (string) $line[$position];
        }

        return $row;
    }

    /**
     * @return resource
     */
    private function open()
    {
        $handle = fopen($this->path, 'r');

        if ($handle === false) {
            throw new InvalidArgumentException("Arquivo não encontrado: {$this->path}");
        }

        return $handle;
    }

    /**
     * @param  list<string|null>|false  $line
     * @return list<string>
     */
    private function header(array|false $line): array
    {
        $header = [];

        foreach ($line === false ? [] : $line as $position => $name) {
            $name = (string) $name;
            $header[] = trim($position === 0 ? preg_replace('/^\xEF\xBB\xBF/', '', $name) ?? $name : $name);
        }

        foreach ($this->required as $column) {
            if (! in_array($column, $header, true)) {
                throw new InvalidArgumentException('Coluna obrigatória ausente em '.basename($this->path).": {$column}");
            }
        }

        return $header;
    }
}
