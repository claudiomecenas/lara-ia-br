<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Fills what the WhatsApp sending phase needs on the data that already existed.
 * Plain SQL on purpose: no model events, safe to run from a migration.
 */
final class WhatsappBackfill
{
    /**
     * `last_inbound_at` of the open conversations (not simulated, not legacy) from their last
     * message of the client. Returns how many conversations changed.
     */
    public static function lastInboundAt(): int
    {
        return DB::affectingStatement(<<<'SQL'
            update conversations
            set last_inbound_at = last.sent_at
            from (
                select conversation_id, max(created_at) as sent_at
                from messages
                where type = 'inbound'
                group by conversation_id
            ) as last
            where last.conversation_id = conversations.id
              and conversations.closed_at is null
              and conversations.is_simulation = false
              and conversations.is_legacy = false
              and conversations.last_inbound_at is null
            SQL);
    }
}
