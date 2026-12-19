<?php

namespace App\Support;

use App\Enums\ContactEmailAlert;

/**
 * What one email harvest of a conversation did.
 */
final readonly class HarvestResult
{
    /**
     * @param  list<array{contact_id: int, email: string, alert: ?ContactEmailAlert}>  $emails  the addresses this run added
     */
    public function __construct(
        public int $added = 0,
        public int $firstEmail = 0,
        public int $suspectedTypos = 0,
        public int $otherContact = 0,
        public array $emails = [],
    ) {}
}
