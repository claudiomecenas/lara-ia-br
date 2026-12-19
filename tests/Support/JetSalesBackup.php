<?php

namespace Tests\Support;

use Illuminate\Support\Str;

/**
 * Writes a JetSales backup folder (tickets.csv and messages.csv) with invented data, in the
 * same shape as the real export: `;` separated, UTF-8 with BOM, quoted text with line breaks.
 */
final class JetSalesBackup
{
    public const array TICKET_COLUMNS = ['id', 'contactId', 'status', 'userId', 'queueId', 'lastMessage', 'createdAt', 'updatedAt', 'closedAt'];

    public const array MESSAGE_COLUMNS = ['id', 'ticketId', 'contactId', 'body', 'fromMe', 'mediaType', 'mediaUrl', 'ack', 'createdAt'];

    public const array CONTACT_COLUMNS = ['id', 'name', 'number', 'email', 'isGroup', 'createdAt', 'updatedAt'];

    /**
     * @param  list<array<string, string>>  $tickets
     * @param  list<array<string, string>>  $messages
     * @param  string  $rawMessageLines  lines appended to messages.csv as they are (malformed ones)
     * @param  list<array<string, string>>|null  $contacts  rows of contacts.csv; null leaves the file out
     */
    public static function write(array $tickets, array $messages, string $rawMessageLines = '', ?array $contacts = null): string
    {
        $directory = sys_get_temp_dir().'/jetsales-backup-'.Str::random(12);
        mkdir($directory);

        self::writeFile($directory.'/tickets.csv', self::TICKET_COLUMNS, array_map(self::ticket(...), $tickets));
        self::writeFile($directory.'/messages.csv', self::MESSAGE_COLUMNS, array_map(self::message(...), $messages), $rawMessageLines);

        if ($contacts !== null) {
            self::writeFile($directory.'/contacts.csv', self::CONTACT_COLUMNS, array_map(self::contact(...), $contacts));
        }

        return $directory;
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    public static function contact(array $overrides = []): array
    {
        return [...[
            'id' => '500050',
            'name' => 'Paula Inventada',
            'number' => '5511987650050',
            'email' => '',
            'isGroup' => 'false',
            'createdAt' => '2026-11-09T13:20:00.000Z',
            'updatedAt' => '2026-11-09T13:25:00.000Z',
        ], ...$overrides];
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    public static function ticket(array $overrides = []): array
    {
        return [...[
            'id' => '700001',
            'contactId' => '500001',
            'status' => 'closed',
            'userId' => '342',
            'queueId' => '230',
            'lastMessage' => 'Até a próxima!',
            'createdAt' => '2024-03-05T14:30:00.000Z',
            'updatedAt' => '2024-03-06T10:00:00.000Z',
            'closedAt' => '2024-03-06T09:00:00.000Z',
        ], ...$overrides];
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    public static function message(array $overrides = []): array
    {
        return [...[
            'id' => (string) Str::uuid(),
            'ticketId' => '700001',
            'contactId' => '500001',
            'body' => 'Olá, gostaria de um orçamento',
            'fromMe' => 'false',
            'mediaType' => 'chat',
            'mediaUrl' => '',
            'ack' => '3',
            'createdAt' => '2024-03-05T14:31:00.000Z',
        ], ...$overrides];
    }

    /**
     * @param  list<string>  $columns
     * @param  list<array<string, string>>  $rows
     */
    public static function writeFile(string $path, array $columns, array $rows, string $rawLines = ''): void
    {
        $handle = fopen($path, 'w');
        assert($handle !== false);

        fwrite($handle, "\xEF\xBB\xBF".implode(';', $columns)."\n");

        foreach ($rows as $row) {
            fputcsv($handle, array_map(fn (string $column): string => $row[$column] ?? '', $columns), ';', '"', '');
        }

        fwrite($handle, $rawLines);
        fclose($handle);
    }
}
