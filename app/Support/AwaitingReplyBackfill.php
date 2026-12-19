<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Fills `awaiting_reply_since` from the messages, for the open conversations that already
 * existed and for the ones the legacy promotion brings to the board. Plain SQL on purpose:
 * no model events, safe to run from a migration.
 */
final class AwaitingReplyBackfill
{
    /**
     * The client waits since their first message after the last reply of the team or of the AI
     * (since their first message at all when nobody answered). A conversation the AI handed off
     * and the team has not answered since waits at least since the handoff. Returns how many
     * conversations were written.
     */
    public static function run(?int $conversationId = null): int
    {
        $only = $conversationId === null ? '' : 'and c.id = ?';

        return DB::affectingStatement(<<<SQL
            update conversations
            set awaiting_reply_since = waits.since
            from (
                select c.id,
                    case
                        when c.handed_off_at is not null and not exists (
                            select 1 from messages m
                            where m.conversation_id = c.id and m.type = 'outbound' and m.created_at >= c.handed_off_at
                        ) then least(c.handed_off_at, first_inbound.at)
                        else first_inbound.at
                    end as since
                from conversations c
                left join lateral (
                    select m.created_at as at, m.id
                    from messages m
                    where m.conversation_id = c.id and m.type in ('outbound', 'ai')
                    order by m.created_at desc, m.id desc
                    limit 1
                ) last_reply on true
                left join lateral (
                    -- Same second as the reply (second-precision legacy data): the id tells the order.
                    select min(m.created_at) as at
                    from messages m
                    where m.conversation_id = c.id and m.type = 'inbound'
                      and (last_reply.id is null or (m.created_at, m.id) > (last_reply.at, last_reply.id))
                ) first_inbound on true
                where c.closed_at is null
                  and c.is_simulation = false
                  and c.is_legacy = false
                  {$only}
            ) as waits
            where waits.id = conversations.id
              and conversations.awaiting_reply_since is distinct from waits.since
            SQL, $conversationId === null ? [] : [$conversationId]);
    }
}
