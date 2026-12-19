<?php

namespace App\Support\JetSales;

/**
 * Counters of one run (or dry run) that brings the open JetSales tickets to the board.
 */
final class LegacyPromotionReport
{
    /** Days of recent activity asked for; 0 = no date filter. */
    public int $recentDays = 0;

    /** Legacy conversations whose ticket was open or pending in the last imported backup. */
    public int $candidates = 0;

    public int $promoted = 0;

    /** @var array<string, int> stage name => promoted conversations */
    public array $byStage = [];

    /** @var array<string, int> user name or "Sem responsável" => promoted conversations */
    public array $byAssignee = [];

    /** Promoted conversations whose last message is of the client: they enter as unread. */
    public int $awaitingReply = 0;

    /** Promoted conversations outside the 24h WhatsApp window: only a template can resume them. */
    public int $outsideWindow = 0;

    /** Promoted into a stage that is inactive: the owner should move them. */
    public int $inactiveStage = 0;

    /** @var array<string, int> reason (inactive, has_open_conversation, contact_trashed, older_ticket) => tickets left in the legacy */
    public array $kept = [];
}
