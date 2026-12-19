<?php

namespace Tests\Support;

use App\Services\LaraTransfer\ClientLookup;
use App\Services\LaraTransfer\ClientPhoneUpdate;
use App\Services\LaraTransfer\ClientPhoneUpdateStatus;
use App\Services\LaraTransfer\ClientsPage;
use App\Services\LaraTransfer\LaraTransferClient;
use App\Services\LaraTransfer\LaraTransferClientRow;
use App\Services\LaraTransfer\LaraTransferUnavailable;

final class FakeLaraTransferClient implements LaraTransferClient
{
    /** @var array<string, ClientLookup> */
    private array $clients = [];

    /** @var list<array{name: string, phone: string}> */
    private array $searchResults = [];

    /** @var list<LaraTransferClientRow> */
    private array $clientRows = [];

    private int $perPage = 500;

    private ?int $failingPage = null;

    private bool $failing = false;

    private int $calls = 0;

    private ?int $reportedTotal = null;

    /** @var list<array{clientId: int, phone: string, notes: list<string>}> */
    private array $phoneUpdates = [];

    private ?ClientPhoneUpdate $nextPhoneUpdate = null;

    public function withClient(string $phone, ClientLookup $lookup): self
    {
        $this->clients[$phone] = $lookup;

        return $this;
    }

    /**
     * @param  list<array{name: string, phone: string}>  $results
     */
    public function withSearchResults(array $results): self
    {
        $this->searchResults = $results;

        return $this;
    }

    /**
     * @param  list<LaraTransferClientRow>  $rows
     */
    public function withClientRows(array $rows, int $perPage = 500): self
    {
        $this->clientRows = $rows;
        $this->perPage = max(1, $perPage);

        return $this;
    }

    public function withReportedTotal(int $total): self
    {
        $this->reportedTotal = $total;

        return $this;
    }

    public function failingOnPage(int $page): self
    {
        $this->failingPage = $page;

        return $this;
    }

    public function clientsPage(int $page): ClientsPage
    {
        $this->calls++;

        if ($this->failing || $this->failingPage === $page) {
            throw new LaraTransferUnavailable('LaraTransfer indisponível (fake)');
        }

        $total = count($this->clientRows);

        return new ClientsPage(
            array_values(array_slice($this->clientRows, ($page - 1) * $this->perPage, $this->perPage)),
            max(1, (int) ceil($total / $this->perPage)),
            $this->reportedTotal ?? $total,
        );
    }

    public function failing(): self
    {
        $this->failing = true;

        return $this;
    }

    public function calls(): int
    {
        return $this->calls;
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function findByPhone(string $phone): ?ClientLookup
    {
        $this->calls++;

        if ($this->failing) {
            throw new LaraTransferUnavailable('LaraTransfer indisponível (fake)');
        }

        return $this->clients[$phone] ?? null;
    }

    public function searchClients(string $query): array
    {
        $this->calls++;

        if ($this->failing) {
            throw new LaraTransferUnavailable('LaraTransfer indisponível (fake)');
        }

        return $this->searchResults;
    }

    public function nextPhoneUpdate(ClientPhoneUpdate $result): self
    {
        $this->nextPhoneUpdate = $result;

        return $this;
    }

    /**
     * @return list<array{clientId: int, phone: string, notes: list<string>}>
     */
    public function phoneUpdates(): array
    {
        return $this->phoneUpdates;
    }

    public function updateClientPhone(int $clientId, string $phone, array $notes): ClientPhoneUpdate
    {
        $this->calls++;

        if ($this->failing) {
            throw new LaraTransferUnavailable('LaraTransfer indisponível (fake)');
        }

        $this->phoneUpdates[] = ['clientId' => $clientId, 'phone' => $phone, 'notes' => $notes];

        $result = $this->nextPhoneUpdate ?? new ClientPhoneUpdate(ClientPhoneUpdateStatus::Updated);
        $this->nextPhoneUpdate = null;

        return $result;
    }
}
