<?php

namespace App\Services\LaraTransfer;

final readonly class ClientLookup
{
    /**
     * @param  list<array<string, mixed>>  $transfers
     */
    public function __construct(
        public string $name,
        public ?string $since,
        public int $transfersCount,
        public array $transfers,
    ) {}

    /**
     * @return array{name: string, since: string|null, transfers_count: int, transfers: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'since' => $this->since,
            'transfers_count' => $this->transfersCount,
            'transfers' => $this->transfers,
        ];
    }
}
