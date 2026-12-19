<?php

namespace App\Support\JetSales;

/**
 * Counters of one JetSales legacy import (or dry run).
 */
final class LegacyImportReport
{
    /** Contacts of contacts.csv unknown to Lara Atende that were created. */
    public int $contactsCreated = 0;

    /** Contacts of contacts.csv unknown by JetSales id that matched an existing contact by phone. */
    public int $contactsLinked = 0;

    /** @var array<string, int> reason (group, invalid_phone, ...) => contacts of contacts.csv left out */
    public array $contactsSkipped = [];

    /** Ticket rows read, skipped ones included. */
    public int $ticketsRead = 0;

    public int $ticketsCreated = 0;

    /** Tickets imported before, refreshed with the newer backup. */
    public int $ticketsUpdated = 0;

    /** Tickets whose conversation left the legacy (promoted to the board); never touched. */
    public int $ticketsOnBoard = 0;

    /** @var array<string, int> reason (contact_not_found, invalid_row) => tickets */
    public array $ticketsSkipped = [];

    /** @var array<string, int> stage name => accepted tickets */
    public array $byStage = [];

    /** @var array<string, int> user name or "Sem responsável" => accepted tickets */
    public array $byAssignee = [];

    /** @var array<string, int> open, pending or closed => accepted tickets */
    public array $byStatus = [];

    /** Well-formed message rows read, skipped ones included. */
    public int $messagesRead = 0;

    public int $messagesCreated = 0;

    public int $messagesAlreadyImported = 0;

    /** @var array<string, int> reason (malformed_line, invalid_row, reaction, revoked, empty, ticket_skipped, ticket_not_found, ticket_on_board) => messages */
    public array $messagesSkipped = [];

    /** @var array<string, int> user name, former attendant name or "Sem assinatura" => accepted messages sent by the company */
    public array $byAuthor = [];

    /**
     * @param  array<string, int>  $counters
     */
    public static function count(array &$counters, string $key, int $amount = 1): void
    {
        if ($amount > 0) {
            $counters[$key] = ($counters[$key] ?? 0) + $amount;
        }
    }
}
