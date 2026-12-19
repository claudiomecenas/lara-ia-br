<?php

namespace Tests\Support;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Writes a temporary JetSales-style .xlsx for tests. All cells are stored as strings,
 * like the real export. Files are deleted by cleanup().
 */
final class JetSalesSpreadsheetFactory
{
    public const array HEADER = [
        'id', 'name', 'number', 'email', 'profilePicUrl', 'pushname', 'isUser', 'isWAContact', 'isGroup',
        'tenantId', 'createdAt', 'updatedAt', 'walletId', 'wallet', 'tags', 'leadStatus', 'firstConnection',
        'companyName', 'funnels',
    ];

    /** @var list<string> */
    private static array $created = [];

    /**
     * @param  list<list<string|null>>  $rows
     * @param  list<string>|null  $header
     */
    public static function make(array $rows, ?array $header = null): string
    {
        $path = sys_get_temp_dir().'/jetsales-'.bin2hex(random_bytes(8)).'.xlsx';
        self::$created[] = $path;

        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($header ?? self::HEADER));

        foreach ($rows as $row) {
            $writer->addRow(new Row(array_map(
                fn ($value): Cell => Cell::fromValue($value === null ? '' : (string) $value),
                $row,
            )));
        }

        $writer->close();

        return $path;
    }

    public static function cleanup(): void
    {
        foreach (self::$created as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        self::$created = [];
    }
}
