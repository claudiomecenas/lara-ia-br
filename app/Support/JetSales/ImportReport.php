<?php

namespace App\Support\JetSales;

use Carbon\CarbonImmutable;

/**
 * Counters of one JetSales import (or dry run).
 */
final class ImportReport
{
    /** Rows read from the spreadsheet, skipped ones included. */
    public int $read = 0;

    /** New contacts. */
    public int $created = 0;

    /** Contacts that already existed in Lara Atende (same phone) and got their first JetSales data. */
    public int $enriched = 0;

    /** Contacts imported before; only their JetSales rows were merged. */
    public int $alreadyImported = 0;

    /** Matched contacts (enriched or already imported) that are in the trash and stay there. */
    public int $trashed = 0;

    /** Accepted rows without a creation date. */
    public int $withoutDate = 0;

    /** Accepted rows whose email was filled but invalid (kept only in jetsales_data). */
    public int $emailsDiscarded = 0;

    /** Oldest and newest creation date among the accepted rows. */
    public ?CarbonImmutable $oldestDate = null;

    public ?CarbonImmutable $newestDate = null;

    /** @var array<string, list<string>> reason => numbers as they came in the spreadsheet */
    public array $skipped = [];

    public function noteDate(CarbonImmutable $date): void
    {
        if ($this->oldestDate === null || $date->lt($this->oldestDate)) {
            $this->oldestDate = $date;
        }

        if ($this->newestDate === null || $date->gt($this->newestDate)) {
            $this->newestDate = $date;
        }
    }

    public function skip(string $reason, string $number): void
    {
        $this->skipped[$reason][] = $number;
    }
}
