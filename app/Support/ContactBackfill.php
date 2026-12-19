<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Fills `uf` and `source` of the contacts that already existed when the columns were added.
 * Plain query builder on purpose: no model events, safe to run from a migration.
 */
final class ContactBackfill
{
    public static function run(): void
    {
        $lastId = 0;

        do {
            $rows = DB::table('contacts')
                ->where('id', '>', $lastId)
                ->orderBy('id')
                ->limit(500)
                ->get(['id', 'phone', 'is_simulation']);

            foreach ($rows as $row) {
                DB::table('contacts')->where('id', $row->id)->update([
                    'uf' => BrazilianStates::fromPhone((string) $row->phone),
                    'source' => self::sourceOf((int) $row->id, (bool) $row->is_simulation),
                ]);

                $lastId = (int) $row->id;
            }
        } while ($rows->count() === 500);
    }

    private static function sourceOf(int $contactId, bool $isSimulation): string
    {
        if ($isSimulation) {
            return 'simulation';
        }

        $hasWhatsapp = DB::table('messages')
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->where('conversations.contact_id', $contactId)
            ->where('messages.type', 'inbound')
            ->whereNotNull('messages.wamid')
            ->exists();

        return $hasWhatsapp ? 'whatsapp' : 'manual';
    }
}
